<?php

declare(strict_types=1);

namespace App\Infrastructure\Imports;

use Safe\Exceptions\FilesystemException;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\fwrite;
use function Safe\rewind;

/** A CSV file's rows as arrays by column name (the first row names the columns); fields may span lines. */
final readonly class Csv
{
    /**
     * @param list<string> $required columns the file must have
     * @return list<array<string, string>>|null null when a required column is missing
     */
    public static function rows(string $bytes, array $required): ?array
    {
        try {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, str_starts_with($bytes, "\xEF\xBB\xBF") ? substr($bytes, 3) : $bytes);
            rewind($stream);
            // phpcs:ignore -- PHP's own fgetcsv: false is the end of the file, an answer
            $header = \fgetcsv($stream, null, ',', '"', ''); // @phpstan-ignore theCodingMachineSafe.function
            if (!is_array($header)) {
                fclose($stream);

                return null;
            }
            $columns = array_map(static fn (?string $name): string => trim((string) $name), $header);
            if (array_diff($required, $columns) !== []) {
                fclose($stream);

                return null;
            }
            $rows = [];
            // phpcs:ignore -- PHP's own fgetcsv: false is the end of the file, an answer
            while (($row = \fgetcsv($stream, null, ',', '"', '')) !== false) { // @phpstan-ignore theCodingMachineSafe.function
                if ($row === [null]) {
                    continue; // an empty line
                }
                $named = [];
                foreach ($columns as $index => $column) {
                    $named[$column] = trim($row[$index] ?? '');
                }
                $rows[] = $named;
            }
            fclose($stream);

            return $rows;
        } catch (FilesystemException) {
            return null;
        }
    }
}
