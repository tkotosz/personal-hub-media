<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use App\Domain\Exports;
use App\Domain\NoSuchExport;
use App\Domain\Source;
use App\Domain\UnreadableExport;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use RuntimeException;

/**
 * The exports the owner uploaded to the service's own folder of the hub's files (`media/…`, for
 * example `media/imports/animelist.xml.gz`), read through Flysystem (the files service through
 * `tkotosz/personal-hub-flysystem`, rooted at the `media` folder) and turned into entries by the
 * reader of their source. Only that folder is read; at most 20 MB.
 */
final readonly class FilesExports implements Exports
{
    public const string FOLDER = 'media';
    private const int MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(private FilesystemOperator $files)
    {
    }

    public function read(string $path, Source $source): array|NoSuchExport|UnreadableExport
    {
        $inFolder = self::inFolder($path);
        if ($inFolder === null) {
            return new NoSuchExport($path);
        }
        try {
            if (!$this->files->fileExists($inFolder)) {
                return new NoSuchExport($path);
            }
            if ($this->files->fileSize($inFolder) > self::MAX_BYTES) {
                return new UnreadableExport($path, 'larger than 20 MB');
            }
            $bytes = $this->files->read($inFolder);
        } catch (FilesystemException $exception) {
            throw new RuntimeException("The export $path could not be read: {$exception->getMessage()}", 0, $exception);
        }
        $entries = match ($source) {
            Source::MyAnimeList => MyAnimeListExport::entries($bytes),
            Source::Goodreads => GoodreadsExport::entries($bytes),
            Source::ImdbRatings => ImdbRatingsExport::entries($bytes),
            Source::ImdbWatchlist => ImdbWatchlistExport::entries($bytes),
            Source::SteamGamesPage => SteamGamesPage::entries($bytes),
        };

        return is_string($entries) ? new UnreadableExport($path, $entries) : $entries;
    }

    /** `media/imports/x.csv` → `imports/x.csv`; null for a path outside the folder (or not a path). */
    private static function inFolder(string $path): ?string
    {
        $prefix = self::FOLDER . '/';
        if (!str_starts_with($path, $prefix)) {
            return null;
        }
        $rest = substr($path, strlen($prefix));
        foreach (explode('/', $rest) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $rest;
    }
}
