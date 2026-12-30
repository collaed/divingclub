<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Models\LibraryFile;
use App\Models\MemberDetail;
use App\Models\MemberLicence;
use App\Models\Season;
use App\Models\ThemeSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Parses FFESSM's recurring "licence/brevet" invoice — unlike the LAFONT
 * insurance bordereau, this one carries no member names at all, just
 * quantities against fixed article codes (licences, brevet cards, and the
 * club's own national/regional affiliation fees), a billing period, and a
 * total. The real per-member list lives on FFESSM's own portal, so this
 * only reconciles counts against what the club's own records already show
 * for that period — never a name-by-name match.
 *
 * A mismatch is always surfaced, never blocking: the invoice is filed and
 * marked routed regardless, since the per-member source of truth isn't
 * this PDF.
 */
class FfessmInvoiceImportService
{
    /** Licence codes reconciled against MemberLicence; 04 (brevet) is reconciled separately; anything else is a flat club-level fee. */
    private const LICENCE_CODES = ['01', '02', '03'];

    private const BREVET_CODE = '04';

    private const HEADER_INVOICE_NUMBER = '/N°\s*de\s*facture\s*:\s*(\S+)/u';

    private const HEADER_DATE = '/Date\s*:\s*(\d{1,2}\/\d{1,2}\/\d{4})/u';

    private const PERIOD_PATTERN = '/PERIODE\s+DU\s+(\d{1,2}\/\d{1,2}\/\d{4})\s+AU\s+(\d{1,2}\/\d{1,2}\/\d{4})/u';

    private const GRAND_TOTAL_PATTERN = '/Montant total\s+([\d\s\x{A0}\x{202F}]+,\d{2})\s*€/u';

    // A row's Article column can wrap onto 1-2 continuation lines when its
    // own text is long (e.g. "03 LICENCE" / "ENFANT (-12" / "ANS) 2027") —
    // but the Description column always carries the full human-readable
    // name on the row's own first line, so matching just that first line
    // (anchored on the leading quantity digit) is enough; continuation
    // lines never start with a digit and are simply not matched.
    private const ROW_PATTERN = '/^[ \t]*(\d+)[ \t]+(\d{2})\s+\S.*?[ \t]{2,}(.+?)[ \t]{2,}([\d\s\x{A0}\x{202F}]+,\d{2})\s*€[ \t]+([\d\s\x{A0}\x{202F}]+,\d{2})\s*€[ \t]*$/mu';

    /**
     * @return array{
     *     invoice_number: string|null, invoice_date: string|null,
     *     period_start: string|null, period_end: string|null,
     *     lines: array<int, array{code: string, description: string, qty: int, unit_price: float, total: float}>,
     *     grand_total: float|null,
     *     licence_expected: int, licence_actual: int,
     *     brevet_expected: int, brevet_actual: int,
     *     club_fee_total: float,
     *     period_unparseable: bool,
     * }
     */
    /** Reads just the invoice number from the header, before any other check — lets the caller detect a duplicate upload first. */
    public function peekInvoiceNumber(string $text): ?string
    {
        return preg_match(self::HEADER_INVOICE_NUMBER, $text, $m) ? $m[1] : null;
    }

    public function import(string $text): array
    {
        if (! preg_match(self::HEADER_INVOICE_NUMBER, $text, $numberMatch)) {
            throw new \RuntimeException('Unrecognised FFESSM invoice: no invoice number found.');
        }
        if (! preg_match(self::HEADER_DATE, $text, $dateMatch)) {
            throw new \RuntimeException('Unrecognised FFESSM invoice: no invoice date found.');
        }

        preg_match_all(self::ROW_PATTERN, $text, $rowMatches, PREG_SET_ORDER);
        if ($rowMatches === []) {
            throw new \RuntimeException('Unrecognised FFESSM invoice: no line items found.');
        }

        $lines = array_map(fn (array $m): array => [
            'code' => $m[2],
            'description' => trim($m[3]),
            'qty' => (int) $m[1],
            'unit_price' => $this->toFloat($m[4]),
            'total' => $this->toFloat($m[5]),
        ], $rowMatches);

        $periodStart = null;
        $periodEnd = null;
        if (preg_match(self::PERIOD_PATTERN, $text, $periodMatch)) {
            try {
                $periodStart = Carbon::createFromFormat('d/m/Y', $periodMatch[1])->startOfDay();
                $periodEnd = Carbon::createFromFormat('d/m/Y', $periodMatch[2])->endOfDay();
            } catch (\InvalidArgumentException) {
                $periodStart = null;
                $periodEnd = null;
            }
        }
        $periodUnparseable = $periodStart === null || $periodEnd === null;

        $grandTotal = preg_match(self::GRAND_TOTAL_PATTERN, $text, $totalMatch) ? $this->toFloat($totalMatch[1]) : null;

        $licenceExpected = array_sum(array_map(fn (array $l): int => in_array($l['code'], self::LICENCE_CODES, true) ? $l['qty'] : 0, $lines));
        $brevetExpected = array_sum(array_map(fn (array $l): int => $l['code'] === self::BREVET_CODE ? $l['qty'] : 0, $lines));
        $clubFeeTotal = round(array_sum(array_map(
            fn (array $l): float => in_array($l['code'], [...self::LICENCE_CODES, self::BREVET_CODE], true) ? 0.0 : $l['total'],
            $lines,
        )), 2);

        $federationId = Federation::where('acronym', 'FFESSM')->value('id');

        $licenceActual = 0;
        $brevetActual = 0;
        if ($periodStart !== null && $periodEnd !== null && $federationId) {
            $licenceActual = MemberLicence::where('federation_id', $federationId)
                ->whereBetween('licence_request_date', [$periodStart, $periodEnd])
                ->count();
            $brevetActual = MemberDetail::whereBetween('brevet_date', [$periodStart, $periodEnd])->count();
        }

        return [
            'invoice_number' => $numberMatch[1],
            'invoice_date' => $dateMatch[1],
            'period_start' => $periodStart?->format('d/m/Y'),
            'period_end' => $periodEnd?->format('d/m/Y'),
            'lines' => $lines,
            'grand_total' => $grandTotal,
            'licence_expected' => $licenceExpected,
            'licence_actual' => $licenceActual,
            'brevet_expected' => $brevetExpected,
            'brevet_actual' => $brevetActual,
            'club_fee_total' => $clubFeeTotal,
            'period_unparseable' => $periodUnparseable,
        ];
    }

    private function toFloat(string $amount): float
    {
        $normalized = str_replace(["\u{A0}", "\u{202F}", ' '], '', $amount);

        return (float) str_replace(',', '.', $normalized);
    }

    /** Files the original invoice PDF into the Library, same '/Bureau/Compta/{season}' convention as the insurance bordereau. */
    public function file(DocumentIntake $intake, array $importResult): ?LibraryFile
    {
        if (! $intake->uploaded_by || ! Storage::disk('local')->exists($intake->file_path)) {
            return null;
        }

        $invoiceNumber = $importResult['invoice_number'] ?? $intake->original_filename;
        $invoiceDate = isset($importResult['invoice_date'])
            ? Carbon::createFromFormat('d/m/Y', $importResult['invoice_date'])
            : ($intake->created_at ?? now());

        $path = 'library/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, Storage::disk('local')->get($intake->file_path));

        $duesYear = (int) Season::currentDuesYear($invoiceDate);

        $previousLocale = App::getLocale();
        App::setLocale(ThemeSetting::get('default_locale', config('app.locale')));
        try {
            $description = __('Facture FFESSM :number.', ['number' => $invoiceNumber]);
        } finally {
            App::setLocale($previousLocale);
        }

        return LibraryFile::create([
            'filename' => basename($path),
            'original_name' => "Facture FFESSM {$invoiceDate->format('d-m-Y')} - {$invoiceNumber}.pdf",
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => Storage::disk('local')->size($path),
            'folder' => '/Bureau/Compta/'.($duesYear - 1).'-'.$duesYear,
            'visibility' => 'bureau',
            'description' => $description,
            'uploaded_by' => $intake->uploaded_by,
        ]);
    }
}
