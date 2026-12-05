<?php

declare(strict_types=1);

namespace App\Helpers;

use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvStreamer
{
    /**
     * Stream a CSV download. $rows must be an iterable of plain arrays —
     * pass a generator (e.g. wrapping a query's ->cursor()) when the source
     * is too large to load into memory at once.
     *
     * @param  array<int, string>  $headerRow
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function download(
        string $filename,
        array $headerRow,
        iterable $rows,
        string $delimiter = ',',
        bool $bom = false,
        string $contentType = 'text/csv',
    ): StreamedResponse {
        $responseHeaders = [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return response()->stream(function () use ($headerRow, $rows, $delimiter, $bom): void {
            $out = fopen('php://output', 'w');
            if ($bom) {
                fwrite($out, "\xEF\xBB\xBF");
            }
            fputcsv($out, $headerRow, $delimiter);
            foreach ($rows as $row) {
                fputcsv($out, $row, $delimiter);
            }
            fclose($out);
        }, 200, $responseHeaders);
    }
}
