<?php

declare(strict_types=1);

namespace App\Tests\Unit\Imports;

use App\Domain\EntryFields;
use App\Domain\Source;
use App\Infrastructure\Imports\GoodreadsExport;
use PHPUnit\Framework\TestCase;

final class GoodreadsFollowTest extends TestCase
{
    public function testOwnerFieldsAndRereads(): void
    {
        $csv = "Book Id,Title,Author,My Rating,Exclusive Shelf,Date Read,Read Count,Private Notes\n"
            . "1,Other,A,4.0,read,2024/02/29,3,ignored\n2,Other,A,0,custom,2023/02/29,1,ignored\n";
        $rows = GoodreadsExport::entries($csv);
        self::assertIsArray($rows);
        $old = new EntryFields(originalTitle: 'Mine', status: 'paused', note: 'Mine', times: 2);
        $new = Source::Goodreads->follow($old, $rows[0]->fields);
        self::assertNotNull($new);
        self::assertSame(['Mine', 'Mine', 'finished', 4, 5, '2024-02-29', 3], [
            $new->originalTitle, $new->note, $new->status, $new->ratingScore,
            $new->ratingScale, $new->finishedOn, $new->times,
        ]);
        self::assertNull(Source::Goodreads->follow($new, $rows[0]->fields));
        self::assertNull($rows[1]->fields->finishedOn);
        self::assertNull(Source::Goodreads->follow($new, $rows[1]->fields, $rows[1]->knownShelf));
    }
}
