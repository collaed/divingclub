<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $category
 * @property string|null $cert_type
 * @property string|null $file_path
 * @property string|null $original_filename
 * @property string|null $mime_type
 * @property string|null $size_bytes
 * @property Carbon|null $date_established
 * @property Carbon|null $expiry_date
 * @property bool $is_verified
 * @property string|null $verified_by
 * @property Carbon|null $verified_at
 * @property Carbon|null $rejected_at
 * @property int|null $rejected_by
 * @property string|null $review_comment
 * @property string|null $superseded_by
 * @property bool $is_current
 * @property bool $is_compliant
 * @property string|null $compliance_notes
 * @property Carbon|null $reminder_30_sent_at
 * @property Carbon|null $reminder_15_sent_at
 * @property Carbon|null $reminder_7_sent_at
 * @property Carbon|null $reminder_0_sent_at
 * @property int|null $restriction_depth_limit_m
 * @property int|null $restriction_dives_per_day
 * @property bool $restriction_no_apnea
 * @property bool $restriction_nitrox_only
 * @property string|null $restriction_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
class Document extends Model
{
    use Auditable;
    use SoftDeletes;

    protected $fillable = ['user_id', 'category', 'cert_type', 'file_path', 'original_filename', 'mime_type', 'size_bytes', 'date_established', 'expiry_date', 'is_verified', 'verified_by', 'verified_at', 'rejected_at', 'rejected_by', 'review_comment', 'superseded_by', 'is_current', 'is_compliant', 'compliance_notes', 'reminder_30_sent_at', 'reminder_15_sent_at', 'reminder_7_sent_at', 'reminder_0_sent_at', 'restriction_depth_limit_m', 'restriction_dives_per_day', 'restriction_no_apnea', 'restriction_nitrox_only', 'restriction_notes'];

    protected function casts(): array
    {
        return [
            'date_established' => 'date',
            'expiry_date' => 'date',
            'verified_at' => 'datetime',
            'rejected_at' => 'datetime',
            'is_verified' => 'boolean',
            'is_current' => 'boolean',
            'is_compliant' => 'boolean',
            'restriction_no_apnea' => 'boolean',
            'restriction_nitrox_only' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A member has at most one current medical certificate — this is the
     * single source of truth for "what counts as the active one", used
     * everywhere a query needs to find it instead of each call site
     * re-deriving the same two conditions.
     *
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    public function scopeCurrentMedical(Builder $query): Builder
    {
        return $query->where('category', 'medical')->where('is_current', true);
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return BelongsTo<User, $this> */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function isRejected(): bool
    {
        return $this->rejected_at !== null;
    }

    /**
     * Pending review: neither verified nor rejected yet. Checks verified_at
     * (not is_verified) so this agrees with MedicalReviewController::index()'s
     * queue query — some legacy documents have is_verified=true with
     * verified_at still null (set true by an older/import path, never through
     * this review flow), which made them appear in the queue yet 404 the
     * moment validate/reject was attempted on them.
     */
    public function isPendingReview(): bool
    {
        return $this->verified_at === null && ! $this->isRejected();
    }

    /** @return BelongsTo<Document, $this> */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'superseded_by');
    }

    public function isExpired(): bool
    {
        return $this->expiry_date && $this->expiry_date->isPast();
    }

    public function daysUntilExpiry(): ?int
    {
        return $this->expiry_date ? (int) now()->startOfDay()->diffInDays($this->expiry_date->startOfDay(), false) : null;
    }

    public function hasRestrictions(): bool
    {
        return $this->restriction_depth_limit_m !== null
            || $this->restriction_dives_per_day !== null
            || $this->restriction_no_apnea
            || $this->restriction_nitrox_only
            || filled($this->restriction_notes);
    }

    /**
     * Short icon+label pairs for the special-care restrictions on this
     * certificate — rendered wherever bureau/instructors/the member
     * themselves need a glance-able warning (event roster, profile).
     * Restrictions live on the certificate, not the profile, so a renewed
     * cert without them clears automatically — nothing to remember to unset.
     *
     * @return array<int, array{icon: string, label: string}>
     */
    public function restrictionBadges(): array
    {
        $badges = [];

        if ($this->restriction_depth_limit_m !== null) {
            $badges[] = ['icon' => '⬇️', 'label' => __('Max :m m', ['m' => $this->restriction_depth_limit_m])];
        }
        if ($this->restriction_dives_per_day !== null) {
            $badges[] = ['icon' => '🔁', 'label' => __('Max :n dives/day', ['n' => $this->restriction_dives_per_day])];
        }
        if ($this->restriction_no_apnea) {
            $badges[] = ['icon' => '🚫', 'label' => __('No apnea')];
        }
        if ($this->restriction_nitrox_only) {
            $badges[] = ['icon' => 'Nx', 'label' => __('Nitrox only')];
        }
        if (filled($this->restriction_notes)) {
            $badges[] = ['icon' => '⚠️', 'label' => $this->restriction_notes];
        }

        return $badges;
    }
}
