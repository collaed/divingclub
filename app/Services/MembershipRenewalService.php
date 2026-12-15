<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Federation;
use App\Models\MemberAccountEntry;
use App\Models\MemberLicence;
use App\Models\MembershipFeeComponent;
use App\Models\MemberStatus;
use App\Models\PaymentExpected;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Membership renewal for one dues season: who has not paid yet, what they are
 * expected to pay (their commitment, else last season's options at this
 * season's prices), which insurance a received amount corresponds to, and
 * marking the season as paid. A season is paid when its dues-year label
 * (e.g. "2027" for 2026-2027) is in the member's cotisation_years.
 */
class MembershipRenewalService
{
    private const EPSILON = 0.005;

    /**
     * MembershipFeeComponent insurance slug -> the exact label the licence
     * row's own "Insurance" dropdown uses (profile/tabs/renewal.blade.php) —
     * the fee component's name ("Assurance Loisir 1 Top") isn't the same
     * string, so this can't be derived mechanically from it.
     */
    private const INSURANCE_SLUG_TO_LABEL = [
        'ass_loisir1' => 'Loisir 1',
        'ass_loisir1top' => 'Loisir 1 Top',
        'ass_loisir2' => 'Loisir 2',
        'ass_loisir2top' => 'Loisir 2 Top',
        'ass_loisir3' => 'Loisir 3',
        'ass_loisir3top' => 'Loisir 3 Top',
        'ass_aucune' => 'Aucune',
    ];

    /** Honoraire members count as paid from 1 October of the season's start year. */
    private const HONORAIRE_PAID_MONTH = 10;

    /** The club's recommended assurance tier, offered to a member with nothing on record. */
    private const DEFAULT_INSURANCE_SLUG = 'ass_loisir1top';

    public function __construct(private FeeCalculationService $fees) {}

    public function hasPaid(User $user, string $year): bool
    {
        return in_array($year, array_map('strval', $user->detail?->cotisation_years ?? []), true);
    }

    /**
     * Current members in good standing to vote in a campaign covering $year:
     * not former, and either honoraire (exempt from paying) or have paid
     * that season's cotisation. Stricter than User::isActive()'s 2-year
     * grace window — voting eligibility is tied to the specific season a
     * campaign covers, not just "currently active".
     *
     * @return Collection<int, User>
     */
    public function eligibleVoters(string $year): Collection
    {
        return User::with(['detail', 'status'])
            ->whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', MemberStatus::inactiveIds()->all()))
            ->get()
            ->filter(fn (User $u): bool => $u->status?->slug === MemberStatus::HONORAIRE_SLUG || $this->hasPaid($u, $year))
            ->sortBy(fn (User $u): string => mb_strtolower(($u->detail?->last_name ?? '').' '.($u->detail?->first_name ?? '')))
            ->values();
    }

    /**
     * Current members (not former, not honoraire) who have not paid the season.
     *
     * @return Collection<int, User>
     */
    public function outstanding(string $year): Collection
    {
        return User::with(['detail', 'status', 'licences'])
            ->whereHas('detail')
            ->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', MemberStatus::inactiveIds()->all()))
            ->whereDoesntHave('status', fn ($q) => $q->where('slug', MemberStatus::HONORAIRE_SLUG))
            ->get()
            ->reject(fn (User $u): bool => $this->hasPaid($u, $year))
            ->sortBy(fn (User $u): string => mb_strtolower(($u->detail?->last_name ?? '').' '.($u->detail?->first_name ?? '')))
            ->values();
    }

    /**
     * The amount to expect: what the member committed to when they did, else
     * their status and last known insurance priced for this season.
     *
     * @return array{amount: float, components: array<string, mixed>, source: string, insurance: string|null}
     */
    public function proposal(User $user, string $year): array
    {
        $committed = PaymentExpected::where('user_id', $user->id)->where('type', 'membership')
            ->where('season_year', $year)->whereIn('status', ['pending', 'partial'])->first();

        if ($committed instanceof PaymentExpected) {
            return [
                'amount' => (float) $committed->amount_due,
                'components' => $committed->components ?? [],
                'source' => 'committed',
                'insurance' => $this->insuranceIn($committed->components ?? []),
            ];
        }

        $insurance = $this->lastInsuranceSlug($user, $year);
        $calc = $this->fees->calculate($user, $year, $insurance ? [$insurance] : []);

        return ['amount' => (float) $calc['amount_due'], 'components' => $calc['components'], 'source' => 'renewal', 'insurance' => $insurance];
    }

    /**
     * Every way the received amount can be explained: the member's commitment,
     * or the base dues plus one insurance tier (or none).
     *
     * @return array<int, array{insurance: string|null, amount: float, components: array<string, mixed>}>
     */
    public function matches(User $user, string $year, float $amount): array
    {
        $found = [];
        foreach ([null, ...$this->insuranceTiers()->pluck('slug')->all()] as $slug) {
            $calc = $this->fees->calculate($user, $year, $slug ? [$slug] : []);
            if (abs((float) $calc['amount_due'] - $amount) < self::EPSILON) {
                $found[] = ['insurance' => $slug, 'amount' => (float) $calc['amount_due'], 'components' => $calc['components']];
            }
        }

        return $found;
    }

    /**
     * What each option would cost, to explain a received amount that matches none.
     *
     * @return array<int, array{insurance: string|null, label: string, amount: float}>
     */
    public function priceList(User $user, string $year): array
    {
        $list = [];
        foreach ([null, ...$this->insuranceTiers()->all()] as $tier) {
            $calc = $this->fees->calculate($user, $year, $tier ? [$tier->slug] : []);
            $list[] = ['insurance' => $tier?->slug, 'label' => $tier?->name ?? __('No insurance'), 'amount' => (float) $calc['amount_due']];
        }

        return $list;
    }

    /**
     * Paid memberships of the season that carry an insurance tier, in the
     * order they were paid: the bureau's list of insurance to register.
     *
     * @return Collection<int, array{payment: PaymentExpected, tier: MembershipFeeComponent}>
     */
    public function insuranceQueue(string $year, bool $includeRegistered = false): Collection
    {
        $tiers = $this->insuranceTiers()->keyBy('slug');

        return PaymentExpected::with('user.detail')
            ->where('type', 'membership')->where('season_year', $year)->where('status', 'paid')
            ->when(! $includeRegistered, fn ($q) => $q->whereNull('insurance_registered_at'))
            ->orderBy('paid_at')->orderBy('id')->get()
            ->map(fn (PaymentExpected $p): array => ['payment' => $p, 'tier' => $tiers->get($this->insuranceIn($p->components ?? []))])
            ->filter(fn (array $row): bool => $row['tier'] instanceof MembershipFeeComponent)
            ->values();
    }

    /** @param  array<string, mixed>  $components */
    public function markPaid(User $user, string $year, float $amount, array $components): PaymentExpected
    {
        $insurance = $this->insuranceIn($components);
        $payment = PaymentExpected::updateOrCreate(
            ['user_id' => $user->id, 'type' => 'membership', 'season_year' => $year],
            [
                'amount_due' => $amount,
                'amount_paid' => $amount,
                'communication' => $this->fees->buildCommunication($user, $year, $insurance ? [$insurance] : []),
                'components' => $components,
                'provisional' => false,
                'status' => 'paid',
                'paid_at' => now(),
                'reconciled_by' => auth()->user()?->name,
                'reconciled_at' => now(),
            ]
        );
        $this->recordSeasonPaid($payment);

        return $payment;
    }

    /**
     * The bureau vouches that the member paid, whatever the amount or channel
     * (hand-to-hand cash, a transfer not yet reconciled, ...). The expected
     * amount is kept, the amount actually received and how it came are recorded.
     *
     * @param  array<string, mixed>  $components
     */
    public function markPaidManually(User $user, string $year, float $received, float $expected, array $components, string $method, ?string $note): PaymentExpected
    {
        $insurance = $this->insuranceIn($components);
        $payment = PaymentExpected::updateOrCreate(
            ['user_id' => $user->id, 'type' => 'membership', 'season_year' => $year],
            [
                'amount_due' => $expected,
                'amount_paid' => $received,
                'communication' => $this->fees->buildCommunication($user, $year, $insurance ? [$insurance] : []),
                'components' => $components,
                'provisional' => false,
                'status' => 'paid',
                'paid_at' => now(),
                'reconciled_by' => auth()->user()?->name,
                'reconciled_at' => now(),
                'payment_method' => $method,
                'note' => $note,
            ]
        );
        $this->recordSeasonPaid($payment);
        $this->creditOverpayment($payment, "Overpaid {$year} dues (recorded manually".($method ? ", {$method}" : '').')');

        return $payment;
    }

    /**
     * A member who paid more than this specific due now effectively has
     * that excess sitting with the club — recorded here rather than silently
     * absorbed into amount_paid with nothing to show for it. The balance is
     * always derived from these entries (MemberAccountEntry::balanceFor()),
     * never a cached running total, so it can't quietly drift the way the
     * Keran Chaussard / Luc Masson mismatch did (one member's bank transfer
     * confirmed against a different member's due, with no trace of the real
     * amount left behind).
     */
    public function creditOverpayment(PaymentExpected $payment, string $reason): void
    {
        $excess = round((float) $payment->amount_paid - (float) $payment->amount_due, 2);
        if ($excess <= 0.0) {
            return;
        }

        MemberAccountEntry::create([
            'user_id' => $payment->user_id,
            'amount' => $excess,
            'reason' => $reason,
            'payment_expected_id' => $payment->id,
        ]);
    }

    /** Add the season's label to the member when a membership payment is fully paid. */
    public function recordSeasonPaid(PaymentExpected $payment): void
    {
        if ($payment->type !== 'membership' || $payment->status !== 'paid' || ! $payment->season_year) {
            return;
        }

        $user = User::with('detail')->find($payment->user_id);
        if ($user?->detail) {
            $this->addSeasonLabel($user, (string) $payment->season_year);
            $this->flagLicenceRenewal($user, $payment);

            // First dues payment on file formally makes someone a member —
            // only backfills a blank field, never overwrites a year already
            // recorded (by hand, or from an earlier season's payment).
            if ($user->detail->adhesion_year === null) {
                $user->detail->update(['adhesion_year' => (int) $payment->season_year]);
            }
        }
    }

    /**
     * Paying confirms the cotisation but the bureau still has to go renew
     * the member's federation licence(s) for the season — flag whichever
     * ones this payment's own fee breakdown says apply, so they surface on
     * the licence-renewal queue. FFESSM is skipped entirely for a member
     * who holds that licence directly with the federation rather than
     * through the club (MemberDetail::ffessm_handled_externally).
     */
    private function flagLicenceRenewal(User $user, PaymentExpected $payment): void
    {
        $components = $payment->components ?? [];
        $season = (string) $payment->season_year;

        $ffessmSlug = $components['ffessm_licence'] ?? null;
        if ($ffessmSlug && $ffessmSlug !== 'lic_aucune' && ! $user->detail?->ffessm_handled_externally) {
            $this->markLicencePending($user, 'FFESSM', $season);
        }

        $flassaState = $components['flassa_state'] ?? null;
        if ($flassaState && $flassaState !== 'not_applicable') {
            $this->markLicencePending($user, 'FLASSA', $season);
        }
    }

    private function markLicencePending(User $user, string $federationAcronym, string $season): void
    {
        $federation = Federation::where('acronym', $federationAcronym)->first();
        if (! $federation) {
            return;
        }

        MemberLicence::firstOrCreate(['user_id' => $user->id, 'federation_id' => $federation->id])
            ->update(['season' => $season, 'licence_request_pending' => true]);
    }

    /** Mark every honoraire as paid once the season's 1 October has passed. */
    public function markHonorairesPaid(string $year, ?Carbon $today = null): int
    {
        $today ??= Carbon::today();
        if ($today->lt(Carbon::create((int) $year - 1, self::HONORAIRE_PAID_MONTH, 1))) {
            return 0;
        }

        $count = 0;
        User::with('detail')->whereHas('detail')
            ->whereHas('status', fn ($q) => $q->where('slug', MemberStatus::HONORAIRE_SLUG))
            ->get()
            ->each(function (User $u) use ($year, &$count): void {
                if (! $this->hasPaid($u, $year)) {
                    $this->addSeasonLabel($u, $year);
                    $count++;
                }
            });

        return $count;
    }

    private function addSeasonLabel(User $user, string $year): void
    {
        $years = array_map('strval', $user->detail->cotisation_years ?? []);
        if (! in_array($year, $years, true)) {
            $years[] = $year;
            sort($years);
            $user->detail->update(['cotisation_years' => $years]);
        }
    }

    /**
     * Members with at least one federation licence still marked "request
     * pending" — the bureau asked for a new licence/card and is waiting on
     * the federation to confirm it.
     *
     * @return Collection<int, User>
     */
    public function pendingLicenceMembers(): Collection
    {
        return User::with(['detail', 'licences.federation'])
            ->whereHas('licences', fn ($q) => $q->where('licence_request_pending', true))
            ->get()
            ->sortBy(fn (User $u): string => mb_strtolower(($u->detail?->last_name ?? '').' '.($u->detail?->first_name ?? '')))
            ->values();
    }

    /**
     * Clear the pending flag for one federation across several members at
     * once — e.g. the FLASSA cards arrived but FFESSM confirmation is still
     * outstanding. A no-op for a member who has no pending licence for that
     * federation.
     *
     * @param  int[]  $userIds
     */
    public function clearLicencePending(array $userIds, string $federationAcronym): int
    {
        return MemberLicence::whereIn('user_id', $userIds)
            ->where('licence_request_pending', true)
            ->whereHas('federation', fn ($q) => $q->where('acronym', $federationAcronym))
            ->update(['licence_request_pending' => false, 'licence_request_date' => now()]);
    }

    /** @return Collection<int, MembershipFeeComponent> */
    private function insuranceTiers(): Collection
    {
        return MembershipFeeComponent::where('is_optional', true)->where('kind', MembershipFeeComponent::KIND_ASSURANCE)
            ->where('slug', '!=', 'ass_aucune')->orderBy('sort_order')->get();
    }

    /** @param  array<string, mixed>  $components */
    public function insuranceIn(array $components): ?string
    {
        return $this->insuranceTiers()->pluck('slug')->first(fn (string $slug): bool => array_key_exists($slug, $components));
    }

    public function insuranceLabelForSlug(?string $slug): ?string
    {
        return $slug ? (self::INSURANCE_SLUG_TO_LABEL[$slug] ?? null) : null;
    }

    /**
     * The insurance a member had last time: the tier on their latest paid
     * membership before this season, else the one on their latest licence
     * ("Loisir 1 Top" → ass_loisir1top). An explicit past "Aucune" (no
     * insurance) is always respected and never defaulted, even when
     * $recommendDefault is set.
     */
    public function lastInsuranceSlug(User $user, string $year, bool $recommendDefault = false): ?string
    {
        $previous = PaymentExpected::where('user_id', $user->id)->where('type', 'membership')
            ->where('status', 'paid')->where('season_year', '<', $year)->orderByDesc('season_year')->first();
        $fromPayment = $previous ? $this->insuranceIn($previous->components ?? []) : null;
        if ($fromPayment) {
            return $fromPayment;
        }

        $type = $user->licences->sortByDesc('season')->pluck('insurance_type')->first(fn ($t): bool => is_string($t) && $t !== '');
        if (! $type) {
            return $recommendDefault ? self::DEFAULT_INSURANCE_SLUG : null;
        }
        if (strtolower(trim($type)) === 'aucune') {
            return null;
        }
        $slug = 'ass_'.strtolower((string) preg_replace('/\s+/', '', $type));
        if ($this->insuranceTiers()->contains('slug', $slug)) {
            return $slug;
        }

        return $recommendDefault ? self::DEFAULT_INSURANCE_SLUG : null;
    }

    /**
     * The insurance slug to preselect for a member filling in the calculator
     * themselves: their actual last-season tier when known, else the club's
     * recommended tier when nothing at all is on record. Unlike
     * lastInsuranceSlug() (used to price what a member probably owes, where
     * guessing must never silently add a charge), this is just a UI
     * suggestion the member can still change or decline.
     */
    public function preselectedInsuranceSlug(User $user, string $year): ?string
    {
        return $this->lastInsuranceSlug($user, $year, recommendDefault: true);
    }
}
