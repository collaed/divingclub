<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClearLicencePendingRequest;
use App\Http\Requests\OverrideRenewalRequest;
use App\Http\Requests\ReceiveRenewalRequest;
use App\Models\BankTransaction;
use App\Models\MemberAccountEntry;
use App\Models\MemberLicence;
use App\Models\MembershipFeeComponent;
use App\Models\PaymentExpected;
use App\Models\Season;
use App\Models\User;
use App\Services\MedicalComplianceService;
use App\Services\MembershipRenewalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class RenewalController extends Controller
{
    public function __construct(private MembershipRenewalService $renewals, private MedicalComplianceService $medical) {}

    public function index(Request $request): View
    {
        $year = (string) $request->input('season_year', Season::currentDuesYear());

        $users = $this->renewals->outstanding($year);
        $unconfirmedUserIds = $this->unconfirmedMatchUserIds($users, $year);

        $rows = $users->map(function (User $u) use ($year, $unconfirmedUserIds): array {
            $committed = PaymentExpected::where('user_id', $u->id)->where('type', 'membership')->where('season_year', $year)->first();
            $proposal = $this->renewals->proposal($u, $year);

            return [
                'user' => $u,
                'proposal' => $proposal,
                'lastPaid' => collect($u->detail?->cotisation_years ?? [])->map(fn ($y): string => (string) $y)->sort()->last(),
                'hasUnconfirmedMatch' => $unconfirmedUserIds->contains($u->id),
                'balance' => MemberAccountEntry::balanceFor($u->id),
                'paidSoFar' => (float) ($committed?->amount_paid ?? 0),
                'lastYearInsuranceLabel' => $this->renewals->insuranceLabelForSlug($this->renewals->lastInsuranceSlug($u, $year)),
                'thisYearInsuranceLabel' => $this->renewals->insuranceLabelForSlug($proposal['insurance']),
            ];
        });

        return view('admin.payments.renewals', [
            'year' => $year,
            'rows' => $rows,
            'total' => $rows->sum(fn (array $r): float => $r['proposal']['amount']),
        ]);
    }

    /**
     * Which of these (still-outstanding) users already have money sitting
     * against their season's dues via bank reconciliation that the bureau
     * hasn't confirmed yet — status 'suggested' (auto-matched) or
     * 'partially_assigned' (a split awaiting confirmation), never
     * 'confirmed' (see BankReconciliationService::confirmMatch(), the only
     * place a PaymentExpected actually turns 'paid'). Distinct from merely
     * having committed to an amount with nothing paid at all.
     *
     * @param  Collection<int, User>  $users
     */
    private function unconfirmedMatchUserIds(Collection $users, string $year): Collection
    {
        $paymentIdsByUser = PaymentExpected::where('type', 'membership')->where('season_year', $year)
            ->whereIn('user_id', $users->pluck('id'))
            ->pluck('user_id', 'id');

        if ($paymentIdsByUser->isEmpty()) {
            return collect();
        }

        return BankTransaction::whereIn('status', ['suggested', 'partially_assigned'])
            ->whereIn('matched_payment_id', $paymentIdsByUser->keys())
            ->pluck('matched_payment_id')
            ->map(fn (int $paymentId): ?int => $paymentIdsByUser->get($paymentId))
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * The bureau received money from a member. With no amount, the proposed
     * amount was received; with one, it must match the proposal or exactly one
     * insurance option (or an option the bureau picked among several).
     */
    public function received(ReceiveRenewalRequest $request, User $user): JsonResponse
    {
        $year = (string) $request->input('season_year');

        if ($already = $this->alreadyPaidResponse($user, $year)) {
            return $already;
        }

        $proposal = $this->renewals->proposal($user, $year);
        $amount = $request->filled('amount') ? round((float) $request->input('amount'), 2) : $proposal['amount'];

        if (abs($amount - $proposal['amount']) < 0.005 && ! $request->has('insurance')) {
            $this->renewals->markPaid($user, $year, $proposal['amount'], $proposal['components']);

            return $this->paid($amount);
        }

        $matches = collect($this->renewals->matches($user, $year, $amount));
        if ($request->has('insurance')) {
            $matches = $matches->where('insurance', $request->input('insurance') ?: null);
        }

        if ($matches->count() === 1) {
            $match = $matches->first();
            $this->renewals->markPaid($user, $year, $match['amount'], $match['components']);

            return $this->paid($amount);
        }

        $priceList = $this->renewals->priceList($user, $year);
        $ambiguous = $matches->count() > 1;

        return response()->json([
            'ok' => false,
            'ambiguous' => $ambiguous,
            'matches' => $matches->map(fn (array $m): array => ['insurance' => $m['insurance'], 'label' => collect($priceList)->firstWhere('insurance', $m['insurance'])['label'] ?? ''])->values(),
            'message' => $ambiguous
                ? __('€:amount matches several options — pick one.', ['amount' => number_format($amount, 2)])
                : __('€:amount matches nothing this member could owe. Expected: :options', [
                    'amount' => number_format($amount, 2),
                    'options' => collect($priceList)->map(fn (array $p): string => $p['label'].' €'.number_format($p['amount'], 2))->implode(' · '),
                ]),
        ], 422);
    }

    public function insurance(Request $request): View
    {
        $year = (string) $request->input('season_year', Season::currentDuesYear());
        $includeRegistered = $request->boolean('all');
        $queue = $this->renewals->insuranceQueue($year, $includeRegistered);

        return view('admin.payments.insurance', [
            'year' => $year,
            'queue' => $queue,
            'includeRegistered' => $includeRegistered,
            'perTier' => $queue->groupBy(fn (array $r): string => $r['tier']->name)->map->count()->sortKeys(),
        ]);
    }

    /**
     * Ticking this box only ever meant "told the federation" — it never
     * touched the member's own licence record, so the Insurance dropdown on
     * their profile (profile/tabs/renewal.blade.php) stayed blank even after
     * a paid, registered insurance tier. Fill it in from what was actually
     * paid, same label the dropdown itself uses.
     */
    public function insuranceRegistered(Request $request, PaymentExpected $payment): JsonResponse
    {
        $registered = $request->boolean('registered', true);
        $payment->update(['insurance_registered_at' => $registered ? now() : null]);

        if ($registered && $payment->user_id) {
            $label = $this->renewals->insuranceLabelForSlug($this->renewals->insuranceIn($payment->components ?? []));
            if ($label) {
                MemberLicence::where('user_id', $payment->user_id)
                    ->whereHas('federation', fn ($q) => $q->where('acronym', 'FFESSM'))
                    ->update(['insurance_type' => $label]);
            }
        }

        return response()->json(['ok' => true, 'registered' => $payment->insurance_registered_at !== null]);
    }

    /** "Member X paid for this season" — accepted as is, with how and how much. */
    public function override(OverrideRenewalRequest $request, User $user): JsonResponse
    {
        $year = (string) $request->input('season_year');

        if ($already = $this->alreadyPaidResponse($user, $year)) {
            return $already;
        }

        $proposal = $this->renewals->proposal($user, $year);
        $received = $request->filled('amount') ? round((float) $request->input('amount'), 2) : $proposal['amount'];

        $payment = $this->renewals->markPaidManually(
            $user, $year, $received, $proposal['amount'], $proposal['components'],
            (string) $request->input('method'), $request->input('note'),
        );

        if ($request->boolean('apply_credit')) {
            $this->applyAvailableCredit($user, $payment, $year, $proposal['amount'] - $received);
        }

        return $this->paid($received);
    }

    /**
     * Never trusts a client-submitted credit amount — re-derives both the
     * shortfall this payment actually left (expected minus what was really
     * received) and the member's current balance server-side, and applies
     * whichever is smaller.
     */
    private function applyAvailableCredit(User $user, PaymentExpected $payment, string $year, float $shortfall): void
    {
        $shortfall = round($shortfall, 2);
        if ($shortfall <= 0.0) {
            return;
        }

        $applied = min(MemberAccountEntry::balanceFor($user->id), $shortfall);
        if ($applied <= 0.0) {
            return;
        }

        MemberAccountEntry::create([
            'user_id' => $user->id,
            'amount' => -$applied,
            'reason' => "Credit applied to {$year} dues",
            'payment_expected_id' => $payment->id,
        ]);
    }

    /**
     * Members whose FFESSM and/or FLASSA licence is still flagged "request
     * pending" — a queue so the bureau can clear several at once instead of
     * saving one profile's licence form at a time.
     */
    public function licences(): View
    {
        $year = Season::currentDuesYear();

        $rows = $this->renewals->pendingLicenceMembers()->map(function (User $u) use ($year): array {
            $insurance = $u->licences->pluck('insurance_type')->first(fn ($t): bool => is_string($t) && $t !== '');
            $payment = PaymentExpected::where('user_id', $u->id)->where('type', 'membership')->where('season_year', $year)->first();

            return [
                'user' => $u,
                'age' => $u->detail?->date_of_birth?->age,
                'cert' => $this->medical->getStatus($u),
                'insurance' => $insurance,
                'amountDue' => $payment?->amount_due,
                'paymentStatus' => $payment?->status,
                'pendingFfessm' => $u->licences->contains(fn ($l): bool => $l->federation?->acronym === 'FFESSM' && $l->licence_request_pending),
                'pendingFlassa' => $u->licences->contains(fn ($l): bool => $l->federation?->acronym === 'FLASSA' && $l->licence_request_pending),
            ];
        });

        return view('admin.payments.licence-renewals', ['year' => $year, 'rows' => $rows]);
    }

    /** Clear the pending flag for one federation across several selected members in one go. */
    public function clearLicencePending(ClearLicencePendingRequest $request): JsonResponse
    {
        $cleared = $this->renewals->clearLicencePending($request->validated('user_ids'), $request->validated('federation'));

        return response()->json(['ok' => true, 'cleared' => $cleared]);
    }

    /**
     * One row per paid membership this season: who paid, how much, and
     * what's still outstanding on their file (medical cert, FFESSM/FLASSA
     * licence renewal, insurance registration) — the bureau's "money
     * received, what do I still need to do about it" view.
     */
    public function checklist(Request $request): View
    {
        $year = (string) $request->input('season_year', Season::currentDuesYear());
        $showResolved = $request->boolean('all');

        $tiers = MembershipFeeComponent::where('is_optional', true)
            ->where('kind', MembershipFeeComponent::KIND_ASSURANCE)->get()->keyBy('slug');

        $rows = PaymentExpected::with('user.detail', 'user.licences.federation')
            ->where('type', 'membership')->where('season_year', $year)->where('status', 'paid')
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->get()
            ->filter(fn (PaymentExpected $p): bool => $p->user !== null)
            ->map(function (PaymentExpected $p) use ($tiers): array {
                $u = $p->user;
                $insuranceSlug = $this->renewals->insuranceIn($p->components ?? []);

                $row = [
                    'payment' => $p,
                    'user' => $u,
                    'cert' => $this->medical->getStatus($u),
                    'pendingFfessm' => $u->licences->contains(fn ($l): bool => $l->federation?->acronym === 'FFESSM' && $l->licence_request_pending),
                    'pendingFlassa' => $u->licences->contains(fn ($l): bool => $l->federation?->acronym === 'FLASSA' && $l->licence_request_pending),
                    'insuranceTier' => $insuranceSlug ? $tiers->get($insuranceSlug) : null,
                ];
                $row['allDone'] = in_array($row['cert']['status'], ['compliant', 'expiring'], true)
                    && ! $row['pendingFfessm'] && ! $row['pendingFlassa']
                    && (! $row['insuranceTier'] || $p->insurance_registered_at !== null);

                return $row;
            });

        if (! $showResolved) {
            $rows = $rows->reject(fn (array $r): bool => $r['allDone']);
        }

        return view('admin.payments.checklist', ['year' => $year, 'showResolved' => $showResolved, 'rows' => $rows->values()]);
    }

    private function paid(float $amount): JsonResponse
    {
        return response()->json(['ok' => true, 'message' => __('Received €:amount — season marked as paid.', ['amount' => number_format($amount, 2)])]);
    }

    /**
     * Guards against double-processing a season that was just settled
     * through another path (another bureau member's stale page, or a bank
     * match confirmed in the meantime) — without this, markPaid()/
     * markPaidManually() would silently overwrite the existing paid record.
     */
    private function alreadyPaidResponse(User $user, string $year): ?JsonResponse
    {
        $existing = PaymentExpected::where('user_id', $user->id)->where('type', 'membership')->where('season_year', $year)->first();
        if ($existing?->status !== 'paid') {
            return null;
        }

        return response()->json([
            'ok' => false,
            'already_paid' => true,
            'message' => __('Already marked paid by :who on :date — not recorded again. Refresh the page.', [
                'who' => $existing->reconciled_by ?? __('someone'),
                'date' => $existing->paid_at?->format('d/m/Y H:i') ?? '?',
            ]),
        ], 409);
    }
}
