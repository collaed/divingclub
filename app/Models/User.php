<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Traits\HasRoles;

/**
 * @method static \Illuminate\Database\Eloquent\Builder|static role(string|array $roles, string $guard = null)
 *
 * @property int $id
 * @property string|null $username
 * @property string|null $primary_email
 * @property string|null $password
 * @property int|null $role_id
 * @property int|null $status_id
 * @property Carbon|null $status_became_inactive_at
 * @property int|null $status_set_id
 * @property Carbon|null $email_verified_at
 * @property string|null $preferred_locale
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read MemberDetail|null $detail
 * @property-read MemberStatus|null $status
 * @property-read StatusSet|null $statusSet
 * @property-read Collection $emails
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use Auditable, HasFactory, HasRoles, Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'username', 'primary_email', 'password', 'role_id', 'status_id', 'status_set_id', 'email_verified_at', 'preferred_locale', 'last_seen_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'status_became_inactive_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Keeps status_became_inactive_at in step with status_id, wherever it's
     * changed from (bureau roster, self-service profile edit, legacy sync) —
     * see MemberStatus::INACTIVE_SLUGS. Drives the GDPR data-retention purge
     * (PurgeExpiredMemberData), so it must stay accurate rather than be set
     * ad hoc by each caller.
     */
    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if (! $user->isDirty('status_id')) {
                return;
            }

            $becameInactive = $user->status_id
                && in_array(MemberStatus::find($user->status_id)?->slug, MemberStatus::INACTIVE_SLUGS, true);

            $user->status_became_inactive_at = $becameInactive ? ($user->status_became_inactive_at ?? now()) : null;
        });
    }

    public function getEmailAttribute(): string
    {
        return $this->primary_email;
    }

    public function getEmailForPasswordReset(): string
    {
        return $this->primary_email;
    }

    /**
     * Applied automatically by Laravel to any notification sent via
     * $this->notify(...) (e.g. the built-in email-verification notice).
     * Anonymous-route sends (see sendPasswordResetNotification()) don't pick
     * this up on their own — those set ->locale() explicitly instead.
     */
    public function preferredLocale(): string
    {
        return $this->preferred_locale ?: 'fr';
    }

    /**
     * Send the reset link to every verified address the member owns, not just
     * the primary one — this is what the forgot-password page promises. The
     * token stays keyed by primary_email (getEmailForPasswordReset), and the
     * reset form re-resolves the member from whichever address they type, so a
     * link opened from a secondary address still validates.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        foreach ($this->passwordResetRecipients() as $address) {
            Notification::route('mail', $address)->notify((new ResetPasswordNotification($token))->locale($this->preferredLocale()));
        }
    }

    /**
     * The primary address (always, even if unverified — never lock a member
     * out) plus every other verified address that still has club mail enabled.
     *
     * @return SupportCollection<int, string>
     */
    protected function passwordResetRecipients(): SupportCollection
    {
        /** @var SupportCollection<int, string> $recipients */
        $recipients = $this->emails()
            ->where('is_verified', true)
            ->where('receive_mail', true)
            ->pluck('email')
            ->push($this->primary_email)
            ->filter()
            ->map(fn ($email): string => mb_strtolower((string) $email))
            ->unique()
            ->values();

        return $recipients;
    }

    public function getEmailForVerification(): string
    {
        return $this->primary_email;
    }

    public function getNameAttribute(): string
    {
        $detail = $this->detail;
        if ($detail && $detail->first_name) {
            return trim($detail->first_name.' '.$detail->last_name);
        }

        return $this->username ?? $this->primary_email;
    }

    /** @return BelongsTo<Role, $this> */
    public function legacyRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return BelongsTo<MemberStatus, $this> */
    public function status(): BelongsTo
    {
        return $this->belongsTo(MemberStatus::class, 'status_id');
    }

    /** @return BelongsTo<StatusSet, $this> */
    public function statusSet(): BelongsTo
    {
        return $this->belongsTo(StatusSet::class, 'status_set_id');
    }

    /** @return HasMany<UserEmail, $this> */
    public function emails(): HasMany
    {
        return $this->hasMany(UserEmail::class);
    }

    /** @return HasOne<UserEmail, $this> */
    public function primaryEmailRecord(): HasOne
    {
        return $this->hasOne(UserEmail::class)->where('is_primary', true);
    }

    /** @return HasMany<UserSocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(UserSocialAccount::class);
    }

    /** @return HasOne<MemberDetail, $this> */
    public function detail(): HasOne
    {
        return $this->hasOne(MemberDetail::class);
    }

    /** @return HasMany<MemberLicence, $this> */
    public function licences(): HasMany
    {
        return $this->hasMany(MemberLicence::class);
    }

    /** @return HasMany<LoginRecord, $this> */
    public function loginRecords(): HasMany
    {
        return $this->hasMany(LoginRecord::class);
    }

    /** @return HasMany<PageVisit, $this> */
    public function pageVisits(): HasMany
    {
        return $this->hasMany(PageVisit::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasMany<PaymentExpected, $this> */
    public function paymentsExpected(): HasMany
    {
        return $this->hasMany(PaymentExpected::class);
    }

    /** @return HasMany<EventRegistration, $this> */
    public function eventRegistrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /** @return HasMany<EquipmentLoan, $this> */
    public function equipmentLoans(): HasMany
    {
        return $this->hasMany(EquipmentLoan::class);
    }

    /** @return HasMany<GdprConsent, $this> */
    public function gdprConsents(): HasMany
    {
        return $this->hasMany(GdprConsent::class);
    }

    /** @return BelongsToMany<CertificationLevel, $this> */
    public function certificationLevels(): BelongsToMany
    {
        return $this->belongsToMany(CertificationLevel::class, 'user_certification_levels')
            ->withPivot('obtained_date', 'is_primary', 'is_primary_freediving', 'display_priority')->withTimestamps();
    }

    /**
     * The starred scuba-track cert, or — when none is starred but the
     * member only holds one scuba cert — that one cert, so a member never
     * shows as "unlevelled" just because nobody has clicked the star yet.
     */
    public function primaryCertification(): ?CertificationLevel
    {
        $certs = $this->relationLoaded('certificationLevels') ? $this->certificationLevels : $this->certificationLevels()->get();
        $starred = $certs->first(fn (CertificationLevel $c) => (bool) $c->pivot?->getAttribute('is_primary'));
        if ($starred) {
            return $starred;
        }

        $scuba = $certs->where('discipline', 'scuba')->where('category', '!=', 'specialty');

        return $scuba->count() === 1 ? $scuba->first() : null;
    }

    /** Same idea as {@see primaryCertification()}, for the freediving track. */
    public function primaryFreedivingCertification(): ?CertificationLevel
    {
        $certs = $this->relationLoaded('certificationLevels') ? $this->certificationLevels : $this->certificationLevels()->get();
        $starred = $certs->first(fn (CertificationLevel $c) => (bool) $c->pivot?->getAttribute('is_primary_freediving'));
        if ($starred) {
            return $starred;
        }

        $freediving = $certs->where('discipline', 'freediving');

        return $freediving->count() === 1 ? $freediving->first() : null;
    }

    /**
     * The one non-specialty certification to show where a UI needs exactly
     * one (dive-group planner cards/badges, the fiche de sécurité). Prefers
     * whichever track the member starred (scuba or freediving), regardless
     * of which one carries the numerically higher rank — two certs can
     * share the same rank value (e.g. FFESSM N3 and CMAS 3 étoiles both
     * rank 60), and sorting by rank alone has no stable tiebreaker then, so
     * which one displays becomes arbitrary and can disagree with the
     * member's own starred choice. Falls back to the highest-ranked cert,
     * tie-broken by id so the choice is at least always the same one, only
     * when nothing is starred.
     */
    /**
     * The deepest depth any of this member's certifications grants them,
     * via DivingPrerogative.max_depth (seeded for FFESSM; other federations
     * aren't mapped yet, so this returns null for them — not a wrong
     * number, just not computed). Purely a certification ceiling: a medical
     * restriction (Document::restriction_depth_limit_m) is separate and,
     * when present, is the stricter number that actually applies.
     */
    public function certificationDepthLimit(): ?int
    {
        $certs = $this->relationLoaded('certificationLevels') ? $this->certificationLevels : $this->certificationLevels()->with('prerogatives')->get();

        $max = $certs->flatMap(fn (CertificationLevel $c) => $c->relationLoaded('prerogatives') ? $c->prerogatives : $c->prerogatives()->get())
            ->max('max_depth');

        return $max !== null ? (int) $max : null;
    }

    /**
     * Caught live: without a discipline, this picked whichever starred cert
     * (scuba or freediving) happened to come first in the relation — a
     * scuba dive's planner could show a member's apnea level instead of
     * their starred scuba cert. Pass 'scuba' or 'freediving' whenever the
     * calling context already knows which one it needs (an event's
     * discipline, a PDF variant); only leave it null for a genuinely
     * discipline-agnostic "whichever is starred" lookup.
     */
    public function bestCertification(?string $discipline = null): ?CertificationLevel
    {
        $certs = $this->relationLoaded('certificationLevels') ? $this->certificationLevels : $this->certificationLevels()->get();
        $nonSpecialty = $certs->where('category', '!=', 'specialty');
        if ($discipline !== null) {
            $nonSpecialty = $nonSpecialty->where('discipline', $discipline);
        }

        $starColumn = match ($discipline) {
            'freediving' => 'is_primary_freediving',
            'scuba' => 'is_primary',
            default => null,
        };

        $starred = $starColumn
            ? $nonSpecialty->first(fn (CertificationLevel $c) => (bool) $c->pivot?->getAttribute($starColumn))
            : $nonSpecialty->first(fn (CertificationLevel $c) => (bool) $c->pivot?->getAttribute('is_primary') || (bool) $c->pivot?->getAttribute('is_primary_freediving'));

        return $starred ?? $nonSpecialty->sortBy([['rank', 'desc'], ['id', 'desc']])->first();
    }

    /**
     * Re-picks and stars the highest-rank cert in each track (scuba and
     * freediving) independently — called after an import adds or updates
     * this user's certifications. Never touches the other track's star,
     * and only ever runs for users an import actually touched; a star set
     * by hand elsewhere (ProfileCertificationController::setPrimary()) is
     * left alone otherwise.
     */
    public function recomputeCertificationStars(): void
    {
        $certs = $this->certificationLevels()->get();

        $this->restarTrack($certs->where('discipline', 'scuba')->where('category', '!=', 'specialty'), 'is_primary');
        $this->restarTrack($certs->where('discipline', 'freediving'), 'is_primary_freediving');
    }

    /** @param  SupportCollection<int, CertificationLevel>  $candidates */
    private function restarTrack(SupportCollection $candidates, string $column): void
    {
        if ($candidates->isEmpty()) {
            return;
        }

        $top = $candidates->sortByDesc('rank')->first();
        $this->certificationLevels()->newPivotQuery()
            ->whereIn('certification_level_id', $candidates->pluck('id'))
            ->update([$column => false]);
        $this->certificationLevels()->updateExistingPivot($top->id, [$column => true]);
    }

    /**
     * One-off backfill for members whose certs predate this star system:
     * stars the highest-rank cert in each track, but only where nobody in
     * that track is starred yet — never overrides an existing star, even
     * one that isn't on the highest-rank cert.
     */
    public function backfillMissingCertificationStars(): void
    {
        $certs = $this->certificationLevels()->get();

        $this->backfillTrack($certs->where('discipline', 'scuba')->where('category', '!=', 'specialty'), 'is_primary');
        $this->backfillTrack($certs->where('discipline', 'freediving'), 'is_primary_freediving');
    }

    /** @param  SupportCollection<int, CertificationLevel>  $candidates */
    private function backfillTrack(SupportCollection $candidates, string $column): void
    {
        $alreadyStarred = $candidates->contains(fn (CertificationLevel $c) => (bool) $c->pivot?->getAttribute($column));
        if ($candidates->isEmpty() || $alreadyStarred) {
            return;
        }

        $top = $candidates->sortByDesc('rank')->first();
        $this->certificationLevels()->updateExistingPivot($top->id, [$column => true]);
    }

    public function isBureau(): bool
    {
        return $this->hasAnyRole(['bureau_master', 'bureau_finance', 'bureau_technical']);
    }

    /**
     * A medical-certificate restriction (depth/dive-count limit, no apnea,
     * no nitrox) is health data — only bureau, instructors, and the member
     * it concerns may see it, never other members browsing an event roster.
     */
    public function canSeeMedicalRestrictionsOf(User $target): bool
    {
        return $this->id === $target->id || $this->isBureau() || $this->hasAnyRole(['instructor', 'instructor_apnea']);
    }

    /** Financial auditor access — the same permission `AuditorController` gates on. */
    public function isAuditor(): bool
    {
        return $this->can('view finances');
    }

    /** First + last initial, e.g. "JD" — same derivation used for the nav avatar. */
    public function initials(): string
    {
        return strtoupper(substr($this->detail?->first_name ?? '?', 0, 1).substr($this->detail?->last_name ?? '', 0, 1));
    }

    /** Ledger transactions confirmed as (at least in part) this member's cotisation. */
    public function cotisationTransactions(): BelongsToMany
    {
        return $this->belongsToMany(LedgerTransaction::class, 'ledger_transaction_member')->withPivot('linked_by')->withTimestamps();
    }

    /** @deprecated Use isBureau() or $user->can('permission') for granular checks. */
    public function isBureauMaster(): bool
    {
        return $this->isBureau();
    }

    /**
     * False only for an account still pending bureau approval — status_id is
     * deliberately left null by SocialAuthController::createNew() until a
     * bureau member assigns a real status. Such a viewer must not see other
     * members' details (directory, trombinoscope, profiles).
     */
    public function isConfirmed(): bool
    {
        return $this->status_id !== null;
    }

    /** @return BelongsToMany<User, $this> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_links', 'minor_user_id', 'guardian_user_id')
            ->withPivot('id', 'relationship')->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function minors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardian_links', 'guardian_user_id', 'minor_user_id')
            ->withPivot('id', 'relationship')->withTimestamps();
    }

    /**
     * Who should actually receive mail addressed to this member. Normally
     * themselves — but a dependant profile's primary_email is a system
     * placeholder (kept unique so DivingClubUserProvider's login lookup
     * stays unambiguous, see its docblock), so mail meant for them is
     * rerouted to their first linked guardian instead, paired with $this so
     * the message can say who it's actually for. Null when no guardian is
     * linked yet — nothing to send to.
     *
     * @return array{recipient: ?self, onBehalfOf: ?self}
     */
    public function mailRecipient(): array
    {
        if (! $this->detail?->no_personal_email) {
            return ['recipient' => $this, 'onBehalfOf' => null];
        }

        $guardian = $this->guardians->first();

        return $guardian ? ['recipient' => $guardian, 'onBehalfOf' => $this] : ['recipient' => null, 'onBehalfOf' => null];
    }

    /**
     * A season is labelled by the calendar year it ends in (e.g. "2027" for
     * Sept 2026–Aug 2027) and spans two calendar years, so during any given
     * calendar year Y a cotisation labelled Y (last season, still covering
     * Jan–Aug of Y) or Y+1 (this season, started Sept of Y) is valid proof
     * of current standing. On 1 Jan, Y itself advances, sliding the window
     * forward — which is what marks last season's non-payers lapsed. See
     * isActive().
     *
     * @return list<string>
     */
    public static function validCotisationYearLabels(): array
    {
        $year = (int) now()->year;

        return [(string) $year, (string) ($year + 1)];
    }

    /**
     * Member is in good standing: cotisation covers a currently-valid season
     * label, or they're honoraire (exempt from ever paying again). This is
     * the single definition of "active member" — see
     * EmailController::resolveGroup() and MemberExportService for the
     * query/column equivalents.
     */
    public function isActive(): bool
    {
        if ($this->status?->slug === 'honoraire') {
            return true;
        }

        return array_intersect(self::validCotisationYearLabels(), $this->detail?->cotisation_years ?? []) !== [];
    }

    /**
     * Query equivalent of isActive(): honoraire, or cotisation covers a
     * currently-valid season label.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn ($q) => $q
            ->whereHas('status', fn ($s) => $s->where('slug', 'honoraire'))
            ->orWhereHas('detail', function ($d): void {
                $d->where(function ($d2): void {
                    foreach (self::validCotisationYearLabels() as $label) {
                        $d2->orWhereJsonContains('cotisation_years', $label);
                    }
                });
            }));
    }

    public function isMinor(): bool
    {
        $dob = $this->detail?->date_of_birth;

        return $dob && $dob->age < 18;
    }

    /** Minors always banned; others check the explicit flag. */
    public function hasPublicPhotosBanned(): bool
    {
        if ($this->isMinor()) {
            return true;
        }

        return (bool) ($this->detail?->public_photos_banned ?? false);
    }

    /** @return HasMany<ParentalConsent, $this> */
    public function parentalConsents(): HasMany
    {
        return $this->hasMany(ParentalConsent::class, 'minor_user_id');
    }

    /**
     * Other members sharing this member's family_id (self-service household
     * grouping, see FamilyController) — empty when not in a family.
     *
     * @return Collection<int, User>
     */
    public function familyMembers(): Collection
    {
        $familyId = $this->detail?->family_id;
        if ($familyId === null) {
            return new Collection;
        }

        return self::whereHas('detail', fn (Builder $q) => $q->where('family_id', $familyId))
            ->where('id', '!=', $this->id)
            ->get();
    }

    /**
     * Everyone this member can act for on the quick-pick screens (event
     * registration, medical-cert upload, dues preview): family_id group
     * members, plus any minor linked only via GuardianLink — e.g. two
     * separated parents who each independently guard the same child but
     * are deliberately not linked to each other as "family". Mirrors
     * canActFor()'s own two paths, so a candidate shown here is always one
     * those screens' backend would actually accept.
     *
     * @return SupportCollection<int, User>
     */
    public function actableFor(): SupportCollection
    {
        return $this->minors->merge($this->familyMembers())->unique('id')->values();
    }

    /**
     * Whether $this may act for $target on the family-scoped convenience
     * screens (event registration quick-pick, medical upload, dues preview):
     * always true for self; true for an existing guardian relation (minors,
     * independent of the family feature); true when both share a family_id.
     * Deliberately simple — the real control is at the point a member is
     * added to a family (mutual confirm for adults, an existing GuardianLink
     * for minors), not a per-action re-check.
     */
    public function canActFor(User $target): bool
    {
        if ($target->is($this)) {
            return true;
        }
        if ($this->minors->contains($target)) {
            return true;
        }
        $myFamilyId = $this->detail?->family_id;

        return $myFamilyId !== null && $target->detail?->family_id === $myFamilyId;
    }

    /**
     * Whether $this can view/edit $target's own Private Info (address,
     * emergency contact, etc.) — needed before a minor with no login of
     * their own can be registered for most sessions. Deliberately narrower
     * than canActFor(): a same-family ADULT (e.g. a spouse) can already
     * act for another adult on the 3 quick-pick screens, but that doesn't
     * extend to editing their private/financial details without being
     * bureau — only an actual guardian of a MINOR gets that here.
     */
    public function canManagePrivateInfoFor(User $target): bool
    {
        return $this->is($target) || $this->isBureau() || ($target->isMinor() && $this->canActFor($target));
    }

    /** Check if profile has the minimum fields needed for dive/pool/training registration. */
    public function hasDiveProfile(): bool
    {
        $d = $this->detail;

        return $d
            && $d->date_of_birth
            && $d->sex
            && $d->phone_mobile
            && $d->emergency_contact_name
            && $d->emergency_contact_phone;
    }

    /** List which required profile fields are still missing. */
    public function missingDiveProfileFields(): array
    {
        $d = $this->detail;
        $missing = [];

        $checks = [
            'date_of_birth' => __('Date of Birth'),
            'sex' => __('Sex'),
            'phone_mobile' => __('Mobile Phone'),
            'emergency_contact_name' => __('Emergency Contact Name'),
            'emergency_contact_phone' => __('Emergency Contact Phone'),
        ];

        foreach ($checks as $field => $label) {
            if (! $d || ! $d->$field) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    /** @return HasMany<PushSubscription, $this> */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * Whether this member holds a current licence for the given federation
     * as of the given date (defaults to today). A licence's `season` column
     * is already the calendar year it's recorded as covering (FFESSM/FLASSA
     * licences run through 31 December of that year — a licence taken from
     * 1 September is recorded for the *following* year via
     * Season::currentDuesYear(), which is where the early-renewal bonus
     * shows up), so it's active as long as that year hasn't passed yet.
     */
    public function hasActiveLicence(Federation $federation, ?Carbon $atDate = null): bool
    {
        $year = ($atDate ?? Carbon::today())->year;

        return $this->licences()
            ->where('federation_id', $federation->id)
            ->where('licence_request_pending', false)
            ->whereNotNull('season')
            ->get()
            ->contains(fn (MemberLicence $l): bool => (int) $l->season >= $year);
    }
}
