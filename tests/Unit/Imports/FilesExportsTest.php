<?php

declare(strict_types=1);

namespace App\Tests\Unit\Imports;

use App\Domain\NoSuchExport;
use App\Domain\Source;
use App\Domain\UnreadableExport;
use App\Infrastructure\Imports\FilesExports;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;

/** Reading an upload from the service's own folder of files: only `media/…`, read by its source's reader. */
final class FilesExportsTest extends TestCase
{
    public function testAnUploadInTheMediaFolderIsRead(): void
    {
        $entries = self::exports(['imports/ratings.csv' => "Const,Your Rating,Title,Title Type\ntt1,7,A Film,Movie\n"])
            ->read('media/imports/ratings.csv', Source::ImdbRatings);

        self::assertIsArray($entries);
        self::assertSame(['imdb:tt1'], $entries[0]->sourceIds);
    }

    public function testAPathOutsideTheFolderOrMissingIsNoExport(): void
    {
        $exports = self::exports(['imports/ratings.csv' => 'x']);

        self::assertEquals(
            new NoSuchExport('activities/x.csv'),
            $exports->read('activities/x.csv', Source::ImdbRatings),
        );
        self::assertEquals(new NoSuchExport('media/../x.csv'), $exports->read('media/../x.csv', Source::ImdbRatings));
        self::assertEquals(new NoSuchExport('media/gone.csv'), $exports->read('media/gone.csv', Source::ImdbRatings));
    }

    public function testAFileOfAnotherKindIsUnreadable(): void
    {
        $read = self::exports(['imports/photo.jpg' => "\xFF\xD8\xFF"])
            ->read('media/imports/photo.jpg', Source::Goodreads);

        self::assertInstanceOf(UnreadableExport::class, $read);
        self::assertStringContainsString('not a Goodreads library export', $read->reason);
    }

    /** @param array<string, string> $files */
    private static function exports(array $files): FilesExports
    {
        $filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        foreach ($files as $path => $bytes) {
            $filesystem->write($path, $bytes);
        }

        return new FilesExports($filesystem);
    }
}
