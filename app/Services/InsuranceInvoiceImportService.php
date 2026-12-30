<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Federation;
use App\Models\MemberLicence;
use App\Models\PaymentExpected;
use App\Models\Season;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Imports an insurance broker's "bordereau d'adhésions valant facture": one
 * row per member enrolled in that batch, with their insurance tier
 * ("Formule"), FFESSM licence number, and enrolment date. Updates each
 * matched member's MemberLicence (insurance_type + registration_date) —
 * never creates a new member, and never guesses a match, same convention
 * FfessmBrevetImportService uses.
 *
 * Deliberately does not touch Payment/Ledger records: the insurer's
 * confirmed level is informational on the member's licence, nothing more.
 * The one exception is reconciling (not blindly setting) the existing
 * insurance_registered_at flag on the matching payment — see
 * reconcilePayment() below.
 */
class InsuranceInvoiceImportService
{
    /** Longest-first so "Loisir 1 Top" matches before "Loisir 1". */
    private const FORMULE_PATTERN = 'Loisir \d Top|Loisir \d|Aucune';

    // `pdftotext -layout` pads every column to its visual width, so a real
    // bordereau's header/row values start well after the line's beginning —
    // [ \t\f]* absorbs that padding without letting \s swallow the newline
    // and anchor on the wrong line. \f specifically: a row that happens to
    // fall right after a page break gets pdftotext's form-feed glued to its
    // start with no newline in between (no repeated header on page 2
    // either), which [ \t]* alone didn't absorb — losing exactly one row on
    // every bordereau long enough to span pages.
    private const HEADER_PATTERN = '/^[ \t\f]*(F\d+)\s+(\d{2}\/\d{2}\/\d{4})\s+(\d+)\s+([\d\s\x{A0}\x{202F}]+,\d{2})\s*€/mu';

    private const ROW_PATTERN = '/^[ \t\f]*(\d{2}\/\d{2}\/\d{4})\s+('.self::FORMULE_PATTERN.')\s+([A-Z]-[\dA-Z]+-\d+)\s+(.+?)\s+([\d\s\x{A0}\x{202F}]+,\d{2})\s*€\s*$/mu';

    public function __construct(private MembershipRenewalService $renewals) {}

    /** Reads just the bordereau number from the header, before any integrity check or import — lets the caller detect a duplicate upload first. */
    public function peekBordereauNumber(string $text): ?string
    {
        return $this->parseHeader($text)['number'];
    }

    /**
     * @return array{
     *     bordereau_number: string|null, date: string|null, declared_count: int|null, declared_total: float|null,
     *     rows: int, updated: int,
     *     unmatched: array<int, string>, ambiguous: array<int, string>, skipped_older: array<int, string>,
     *     caught_up_registrations: array<int, string>, unreconciled_payments: array<int, string>, no_payment_found: array<int, string>,
     *     registration_date_mismatches: array<int, array{name: string, bordereau_date: string, registered_at: string, days: int}>,
     *     row_details: array<int, array{name: string, formule: string, licence_number: string, date: string, amount: float, matched: bool}>,
     * }
     */
    public function import(string $text, string $originalName): array
    {
        $header = $this->parseHeader($text);
        $rows = $this->parseRows($text);

        if ($header['number'] === null || $header['date'] === null || $header['count'] === null || $header['total'] === null) {
            throw new \RuntimeException('Unrecognised bordereau: could not read its header (number, date, row count, and total) — not applying anything.');
        }

        $result = [
            'bordereau_number' => $header['number'],
            'date' => $header['date'],
            'declared_count' => $header['count'],
            'declared_total' => $header['total'],
            'rows' => count($rows),
            'updated' => 0,
            'unmatched' => [],
            'ambiguous' => [],
            'skipped_older' => [],
            'caught_up_registrations' => [],
            'unreconciled_payments' => [],
            'no_payment_found' => [],
            'registration_date_mismatches' => [],
            // Every row, matched or not — the insurer bills for the whole
            // bordereau regardless of whether this app could match a name,
            // so this is what the "Bon à payer" recap totals against, not
            // just the rows that actually updated something.
            'row_details' => [],
        ];

        if ($rows === []) {
            throw new \RuntimeException('Unrecognised bordereau: no member rows found.');
        }

        if (count($rows) !== $header['count']) {
            throw new \RuntimeException("Parsed {$result['rows']} row(s) but the bordereau declares {$header['count']} — not applying anything.");
        }

        $parsedTotal = round(array_sum(array_column($rows, 'amount')), 2);
        if (abs($parsedTotal - $header['total']) > 0.01) {
            throw new \RuntimeException("Parsed total {$parsedTotal}€ does not match the bordereau's declared total {$header['total']}€ — not applying anything.");
        }

        $federationId = Federation::where('acronym', 'FFESSM')->value('id');
        if (! $federationId) {
            throw new \RuntimeException('The FFESSM federation is not configured.');
        }
        $userIndex = $this->buildUserIndex();

        foreach ($rows as $row) {
            $result['row_details'][] = [
                'name' => $row['name'],
                'formule' => $row['formule'],
                'licence_number' => $row['licence_number'],
                'date' => $row['date']->format('d/m/Y'),
                'amount' => $row['amount'],
                'matched' => true,
            ];

            $licence = MemberLicence::where('federation_id', $federationId)->where('licence_number', $row['licence_number'])->first();

            if (! $licence) {
                $key = $this->normalizeKey($row['name']);
                $candidates = $userIndex[$key] ?? [];
                if (count($candidates) === 0) {
                    $result['unmatched'][] = $row['name'];
                    $result['row_details'][array_key_last($result['row_details'])]['matched'] = false;

                    continue;
                }
                if (count($candidates) > 1) {
                    $result['ambiguous'][] = $row['name'];
                    $result['row_details'][array_key_last($result['row_details'])]['matched'] = false;

                    continue;
                }
                $licence = MemberLicence::updateOrCreate(
                    ['user_id' => $candidates[0]->id, 'federation_id' => $federationId],
                    ['licence_number' => $row['licence_number']],
                );
            }

            if ($licence->registration_date && $row['date']->lt($licence->registration_date)) {
                $result['skipped_older'][] = $row['name'];

                continue;
            }

            $licence->update(['insurance_type' => $row['formule'], 'registration_date' => $row['date']]);
            $result['updated']++;

            $this->reconcilePayment($licence->user_id, $row, $result);
        }

        Log::info('Insurance bordereau import finished', ['file' => $originalName] + $result);

        return $result;
    }

    /**
     * By the time the insurer invoices a batch, the bureau should already
     * have ticked "insurance registered" on the matching payment (pay →
     * bureau confirms to the federation → insurer later invoices it).
     * Finding that it wasn't — or that there's no matching payment at all —
     * is itself something to alert on, not something to silently fix.
     *
     * `status === 'paid'` alone only means a bureau member asserted the
     * payment happened (the manual "received"/"mark paid" actions set it
     * unconditionally, cash or otherwise) — it is NOT proof the money was
     * actually matched to a real bank statement line. Only
     * `bank_transaction_id` means that; set exclusively by
     * BankReconciliationService, never by a manual confirm. A paid-but-
     * never-reconciled payment is its own (milder) anomaly, reported
     * alongside, never silently trusted.
     *
     * @param  array{date: Carbon, formule: string, licence_number: string, name: string, amount: float}  $row
     * @param  array{caught_up_registrations: array<int, string>, unreconciled_payments: array<int, string>, no_payment_found: array<int, string>, registration_date_mismatches: array<int, array{name: string, bordereau_date: string, registered_at: string, days: int}>}  &$result
     */
    private function reconcilePayment(?int $userId, array $row, array &$result): void
    {
        if (! $userId) {
            return;
        }

        $payment = PaymentExpected::where('user_id', $userId)
            ->where('type', 'membership')
            ->where('season_year', Season::currentDuesYear($row['date']))
            ->where('status', 'paid')
            ->first();

        $tierResolved = $payment && $this->renewals->insuranceIn($payment->components ?? []) !== null;

        if (! $payment || ! $tierResolved) {
            $result['no_payment_found'][] = $row['name'];

            return;
        }

        if ($payment->bank_transaction_id === null) {
            $result['unreconciled_payments'][] = $row['name'];
        }

        // Captured before the "caught up" write below can touch it — a row
        // this same run just caught up to now() would otherwise always look
        // "mismatched" against a past bordereau date.
        $registeredAt = $payment->insurance_registered_at;

        if ($registeredAt === null) {
            $payment->update(['insurance_registered_at' => now()]);
            $result['caught_up_registrations'][] = $row['name'];

            return;
        }

        $registeredDate = $registeredAt->copy()->setTimezone(config('club.timezone'))->startOfDay();
        $days = abs($registeredDate->diffInDays($row['date'], true));
        if ($days > 7) {
            $result['registration_date_mismatches'][] = [
                'name' => $row['name'],
                'bordereau_date' => $row['date']->format('d/m/Y'),
                'registered_at' => $registeredDate->format('d/m/Y'),
                'days' => (int) round($days),
            ];
        }
    }

    /** @return array{number: string|null, date: string|null, count: int|null, total: float|null} */
    private function parseHeader(string $text): array
    {
        if (! preg_match(self::HEADER_PATTERN, $text, $m)) {
            return ['number' => null, 'date' => null, 'count' => null, 'total' => null];
        }

        return [
            'number' => $m[1],
            'date' => $m[2],
            'count' => (int) $m[3],
            'total' => $this->parseAmount($m[4]),
        ];
    }

    /** @return array<int, array{date: Carbon, formule: string, licence_number: string, name: string, amount: float}> */
    private function parseRows(string $text): array
    {
        if (! preg_match_all(self::ROW_PATTERN, $text, $matches, PREG_SET_ORDER)) {
            return [];
        }

        return array_map(fn (array $m): array => [
            'date' => Carbon::createFromFormat('d/m/Y', $m[1])->startOfDay(),
            'formule' => $m[2],
            'licence_number' => $m[3],
            'name' => trim($m[4]),
            'amount' => $this->parseAmount($m[5]),
        ], $matches);
    }

    private function parseAmount(string $raw): float
    {
        $normalized = str_replace(["\u{A0}", "\u{202F}", ' '], '', $raw);

        return (float) str_replace(',', '.', $normalized);
    }

    /** @return array<string, array<int, User>> */
    private function buildUserIndex(): array
    {
        $index = [];
        foreach (User::whereHas('detail')->with('detail')->get() as $user) {
            $key = $this->normalizeKey(trim(($user->detail->first_name ?? '').' '.($user->detail->last_name ?? '')));
            if ($key === '') {
                continue;
            }
            $index[$key][] = $user;
        }

        return $index;
    }

    private function normalizeKey(string $name): string
    {
        $ascii = str_replace('-', ' ', Str::of($name)->ascii()->upper()->toString());
        $tokens = array_values(array_filter(explode(' ', Str::of($ascii)->squish()->toString())));
        sort($tokens);

        return implode(' ', $tokens);
    }
}
