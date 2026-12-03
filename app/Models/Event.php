<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int|null $joomla_sortie_id
 * @property string|null $title
 * @property string|null $color_hex
 * @property string|null $event_type
 * @property Carbon|null $event_date
 * @property string|null $event_time
 * @property string|null $end_time
 * @property Carbon|null $end_date
 * @property string|null $location
 * @property string|null $weather
 * @property string|null $boat_name
 * @property string|null $boat_registration
 * @property string|null $description
 * @property int|null $responsible_id
 * @property string|null $max_participants
 * @property bool $waiting_list_enabled
 * @property Carbon|null $inscription_open_at
 * @property Carbon|null $inscription_close_at
 * @property bool $inscriptions_closed
 * @property string $registration_mode
 * @property bool $levels_display
 * @property bool $confirmation_required
 * @property string|null $estimated_cost
 * @property Carbon|null $deposit_1_date
 * @property string|null $deposit_1_amount
 * @property Carbon|null $deposit_2_date
 * @property string|null $deposit_2_amount
 * @property Carbon|null $deposit_3_date
 * @property string|null $deposit_3_amount
 * @property int|null $instructor_id
 * @property array $assistant_ids
 * @property string|null $created_by
 * @property Carbon|null $permissions_expire_date
 * @property string|null $status
 * @property bool $is_federated
 * @property string|null $external_slots
 * @property int|null $season_id
 * @property int|null $season_pattern_id
 * @property string|null $participant_email
 * @property string|null $whatsapp_group_url
 * @property int|null $dive_site_id
 * @property int|null $required_federation_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection $registrations
 * @property-read User|null $instructor
 * @property-read User|null $responsible
 * @property-read DiveSite|null $diveSite
 * @property-read Season|null $season
 */
class Event extends Model
{
    use Auditable;
    use HasFactory;
    use SoftDeletes;

    /** Registration modes for `registration_mode`. */
    public const REGISTRATION_MODES = ['open', 'required', 'not_needed'];

    protected $fillable = ['joomla_sortie_id', 'title', 'color_hex', 'event_type', 'focus_group', 'event_date', 'event_time', 'end_time', 'end_date', 'location', 'weather', 'boat_name', 'boat_registration', 'description', 'responsible_id', 'max_participants', 'waiting_list_enabled', 'inscription_open_at', 'inscription_close_at', 'registration_mode', 'inscriptions_closed', 'levels_display', 'confirmation_required', 'estimated_cost', 'trip_settlement_enabled', 'driver_bounty_total', 'local_daily_charge', 'dive_unit_price', 'nitrox_supplement', 'instructor_daily_subsidy', 'dive_days', 'van_count', 'settlement_status', 'deposit_1_date', 'deposit_1_amount', 'deposit_2_date', 'deposit_2_amount', 'deposit_3_date', 'deposit_3_amount', 'instructor_id', 'assistant_ids', 'created_by', 'permissions_expire_date', 'status', 'is_federated', 'external_slots', 'season_id', 'season_pattern_id', 'participant_email', 'whatsapp_group_url', 'dive_site_id', 'required_federation_id'];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'end_date' => 'date',
            'inscription_open_at' => 'datetime',
            'inscription_close_at' => 'datetime',
            'inscriptions_closed' => 'boolean',
            'waiting_list_enabled' => 'boolean',
            'levels_display' => 'boolean',
            'confirmation_required' => 'boolean',
            'trip_settlement_enabled' => 'boolean',
            'assistant_ids' => 'array',
            'deposit_1_date' => 'date',
            'deposit_2_date' => 'date',
            'deposit_3_date' => 'date',
            'permissions_expire_date' => 'date',
        ];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<SeasonPattern, $this> */
    public function seasonPattern(): BelongsTo
    {
        return $this->belongsTo(SeasonPattern::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /** @return BelongsTo<User, $this> */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Federation, $this> */
    public function requiredFederation(): BelongsTo
    {
        return $this->belongsTo(Federation::class, 'required_federation_id');
    }

    /** @return HasMany<EventRegistration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /** The event-wide weight pool — not attributed to one borrower. @return HasMany<EventWeightLoan, $this> */
    public function weightLoans(): HasMany
    {
        return $this->hasMany(EventWeightLoan::class);
    }

    /** @return HasMany<EventPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(EventPhoto::class)->orderByDesc('quality_score');
    }

    /** @return BelongsTo<DiveSite, $this> */
    public function diveSite(): BelongsTo
    {
        return $this->belongsTo(DiveSite::class);
    }

    /** @return HasMany<DiveGroup, $this> */
    public function diveGroups(): HasMany
    {
        return $this->hasMany(DiveGroup::class);
    }

    /** @return HasMany<EventRegistration, $this> */
    public function confirmedRegistrations(): HasMany
    {
        return $this->registrations()->where('status', 'confirmed');
    }

    /**
     * Events that have not been cancelled — the public-visibility rule for
     * calendars and every "upcoming events" list.
     *
     * @param  Builder<Event>  $query
     */
    public function scopeNotCancelled(Builder $query): void
    {
        $query->where('status', '!=', 'cancelled');
    }

    public function waitingRegistrations(): HasMany
    {
        return $this->registrations()->where('status', 'waiting')->orderBy('waiting_list_position');
    }

    /** @return HasMany<ExternalRegistration, $this> */
    public function externalRegistrations(): HasMany
    {
        return $this->hasMany(ExternalRegistration::class);
    }

    public function confirmedCount(): int
    {
        return $this->confirmed_count ?? $this->confirmedRegistrations()->count();
    }

    public function isFull(): bool
    {
        return $this->max_participants && $this->confirmedCount() >= $this->max_participants;
    }

    public function isRegistrationOpen(): bool
    {
        if ($this->inscriptions_closed) {
            return false;
        }
        // 'scheduled' and 'published' are both live states — imports and the
        // season-pattern generator use them interchangeably. Only terminal
        // states (cancelled, completed) close registration.
        if (! in_array($this->status, ['scheduled', 'published'], true)) {
            return false;
        }
        if ($this->inscription_open_at && $this->inscription_open_at->isFuture()) {
            return false;
        }
        if ($this->inscription_close_at && $this->inscription_close_at->isPast()) {
            return false;
        }

        // 'not_needed' does not close registration — instructors still sign up.
        return true;
    }

    public function registrationRequired(): bool
    {
        return $this->registration_mode === 'required';
    }

    public function registrationNotNeeded(): bool
    {
        return $this->registration_mode === 'not_needed';
    }

    /**
     * "Open in Google Maps" link — safe for an <a href>. Never the Embed API
     * URL (that only works inside an iframe).
     */
    public function mapsUrl(): string
    {
        if (! $this->location) {
            return '';
        }

        return 'https://www.google.com/maps/search/?api=1&query='.urlencode($this->location);
    }

    /**
     * Maps Embed API URL — only valid as an <iframe src>. Empty unless a key
     * is configured and the event has a location.
     */
    public function mapsEmbedUrl(): string
    {
        $key = config('club.google_maps_key');
        if (! $this->location || ! is_string($key) || $key === '') {
            return '';
        }

        return 'https://www.google.com/maps/embed/v1/search?key='.$key.'&q='.urlencode($this->location);
    }

    /**
     * Badge / calendar colour for the event's type. Resolves from
     * config/activity_types.php — the single source of truth shared with the
     * instructor-planner legend and the `.activity-*` SCSS classes — so the
     * same event shows the same colour everywhere. An explicit `color_hex`
     * still wins; `match` only covers legacy `event_type` values that predate
     * the config file.
     */
    public function typeColor(): string
    {
        if ($this->color_hex) {
            return $this->color_hex;
        }

        $configured = config("activity_types.{$this->event_type}.color");
        if (is_string($configured)) {
            return $configured;
        }

        return match ($this->event_type) {
            'dive' => '#00695c',
            default => '#6c757d',
        };
    }

    public function tripParticipants(): HasMany
    {
        return $this->hasMany(TripParticipant::class);
    }

    public function tripReceipts(): HasMany
    {
        return $this->hasMany(TripReceipt::class);
    }

    public function hasTripSettlement(): bool
    {
        return (bool) $this->trip_settlement_enabled;
    }

    /** @return HasMany<EventAutomationRule, $this> */
    public function automationRules(): HasMany
    {
        return $this->hasMany(EventAutomationRule::class);
    }

    /**
     * Event start as a single instant (event_date + event_time), or null if
     * either is missing. event_date/event_time are stored as plain
     * date/time-of-day with no timezone of their own — always entered and
     * displayed as club-local wall-clock, so parsed as config('club.timezone')
     * to get a correct absolute instant to compare against now().
     */
    public function startsAt(): ?Carbon
    {
        if (! $this->event_date || ! $this->event_time) {
            return null;
        }

        return Carbon::parse($this->event_date->format('Y-m-d').' '.$this->event_time, config('club.timezone'));
    }

    /**
     * Parse a wall-clock string (e.g. a `datetime-local` input value) as
     * club-local time and convert to UTC for storage. Eloquent's own
     * `datetime` cast does not do this conversion itself — it persists
     * whatever timezone the Carbon instance already carries — so any
     * inscription_open_at/inscription_close_at coming from a human-facing
     * form must go through this before being assigned.
     */
    public static function parseClubLocalToUtc(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value, config('club.timezone'))->utc() : null;
    }
}
