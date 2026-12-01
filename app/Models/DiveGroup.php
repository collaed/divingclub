<?php

declare(strict_types=1);

namespace App\Models;

use App\Http\Controllers\DiveGroupController;
use App\Services\DiveGroupProposalService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $event_id
 * @property string|null $name
 * @property string|null $dive_mode
 * @property string|null $purpose
 * @property string|null $planned_depth
 * @property string|null $planned_duration
 * @property string|null $gas_mix
 * @property string|null $line_number
 * @property string|null $planned_entry_time
 * @property string|null $planned_exit_time
 * @property string|null $notes
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection $members
 * @property-read Event $event
 */
class DiveGroup extends Model
{
    protected $fillable = ['event_id', 'name', 'dive_mode', 'purpose', 'planned_depth', 'planned_duration', 'gas_mix', 'line_number', 'planned_entry_time', 'planned_exit_time', 'notes', 'created_by'];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<DiveGroupMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(DiveGroupMember::class);
    }

    public function leader(): ?DiveGroupMember
    {
        return $this->members()->where('role', 'leader')->first();
    }

    public function divers(): Collection
    {
        return $this->members()->where('role', 'diver');
    }

    /**
     * Supervised vs. autonomous is derived from who leads the group, not
     * picked by the organizer: an instructor-led group is supervised; a
     * group led by a qualified diver, or with no designated leader at all
     * (a peer buddy team), is autonomous — same rule
     * {@see DiveGroupProposalService} already uses for
     * auto-proposed groups. Training/certification stay explicit choices
     * since they describe the dive's purpose, not its supervision
     * structure, so they're returned unchanged.
     *
     * Call after any membership/leader change (see
     * {@see DiveGroupController}) and persist the
     * result — this does not save itself, since callers batch it with the
     * triggering change.
     */
    public function autoDiveMode(): string
    {
        if (in_array($this->dive_mode, ['training', 'certification'], true)) {
            return $this->dive_mode;
        }

        $leader = $this->members->firstWhere('role', 'leader');
        if (! $leader) {
            return 'autonomous';
        }

        $cert = $leader->user->certificationLevels->where('category', '!=', 'specialty')->sortByDesc('rank')->first();
        $isInstructor = $cert?->category === 'instructor' || (bool) $leader->user->detail?->active_instructor;

        return $isInstructor ? 'supervised' : 'autonomous';
    }

    public const DIVE_MODES = ['supervised', 'autonomous', 'training', 'certification'];

    public const GAS_MIXES = [
        'air' => 'Air',
        'nitrox32' => 'Nitrox 32%',
        'nitrox36' => 'Nitrox 36%',
        'nitrox40' => 'Nitrox 40%',
        'trimix' => 'Trimix',
        'O2' => 'O₂ (deco)',
    ];

    /**
     * Group purpose labels, shared by the planner board and the fiche de
     * sécurité PDFs (scuba and apnea) so "Type de plongée"/"Type d'apnée"
     * stay in sync with one source.
     *
     * @return array<string, array{label: string, icon: string, color: string}>
     */
    public static function purposes(): array
    {
        return [
            'explo' => ['label' => __('Exploration'), 'icon' => '🌊', 'color' => '#0d6efd'],
            'exercise' => ['label' => __('Exercise'), 'icon' => '🏋️', 'color' => '#198754'],
            'certify' => ['label' => __('Certification'), 'icon' => '🎓', 'color' => '#dc3545'],
            'autonomous_training' => ['label' => __('Autonomous Training'), 'icon' => '🧭', 'color' => '#fd7e14'],
            'bapteme' => ['label' => __('Try Dive'), 'icon' => '🐠', 'color' => '#20c997'],
            'navigation' => ['label' => __('Navigation'), 'icon' => '🧭', 'color' => '#6f42c1'],
            'night' => ['label' => __('Night Dive'), 'icon' => '🌙', 'color' => '#343a40'],
            'deep' => ['label' => __('Deep Dive'), 'icon' => '⬇️', 'color' => '#003366'],
            'rescue' => ['label' => __('Rescue Exercise'), 'icon' => '🚑', 'color' => '#e74c3c'],
        ];
    }
}
