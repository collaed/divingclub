<?php

declare(strict_types=1);

/**
 * Library file with role-based visibility (public, members, instructors, bureau).
 *
 * @author ClubCEP.eu
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string|null $filename
 * @property string|null $original_name
 * @property string|null $path
 * @property string|null $mime_type
 * @property string|null $size
 * @property string|null $folder
 * @property string|null $visibility
 * @property string|null $description
 * @property string|null $uploaded_by
 * @property Carbon|null $kanban_processed_at
 * @property string|null $kanban_skip_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LibraryFile extends Model
{
    protected $fillable = ['filename', 'original_name', 'path', 'mime_type', 'size', 'folder', 'visibility', 'description', 'uploaded_by', 'kanban_processed_at', 'kanban_skip_reason'];

    protected function casts(): array
    {
        return ['kanban_processed_at' => 'datetime'];
    }

    // Visibility levels ordered from most to least restrictive
    const VISIBILITY_OPTIONS = ['public', 'members', 'instructors', 'auditor', 'bureau'];

    /** Icon/label/Bootstrap-color per visibility tier — single source of truth for the views. */
    public static function visibilityMeta(): array
    {
        return [
            'public' => ['icon' => '🌍', 'label' => __('Public'), 'color' => 'success', 'description' => __('Public — visible to everyone')],
            'members' => ['icon' => '👥', 'label' => __('Members'), 'color' => 'primary', 'description' => __('Members — logged-in members')],
            'instructors' => ['icon' => '🎓', 'label' => __('Instructors'), 'color' => 'info', 'description' => __('Instructors — instructors & bureau')],
            'auditor' => ['icon' => '🧾', 'label' => __('Financial auditors'), 'color' => 'warning', 'description' => __('Financial auditors — bureau & finance auditors')],
            'bureau' => ['icon' => '🔒', 'label' => __('Bureau'), 'color' => 'danger', 'description' => __('Bureau — bureau only')],
        ];
    }

    /**
     * Which visibility tiers are present in each folder — drives the
     * per-folder accessibility badges in the sidebar tree, so a bureau
     * member filing a document can tell at a glance who can already find
     * things in a given folder. Every tier actually present is returned
     * (not a single "ceiling"), since instructors and auditor are parallel
     * tiers rather than nested.
     *
     * @return Collection<string, array<int, string>>
     */
    public static function visibilityTiersByFolder(): Collection
    {
        return static::where('original_name', '!=', '.folder')
            ->get(['folder', 'visibility'])
            ->groupBy(fn (self $row) => self::normalizeFolderPath((string) $row->folder))
            ->map(fn ($rows) => $rows->pluck('visibility')->unique()->values()->all())
            ->filter(fn ($tiers) => $tiers !== []);
    }

    /**
     * Legacy-imported rows (the Joomla sync, FileGator import) store `folder`
     * without a leading slash (e.g. "Bureau/AG 2025"); every path the app
     * itself generates — breadcrumbs, the sidebar tree, new uploads — uses a
     * leading slash ("/Bureau/AG 2025"). Without normalizing, those legacy
     * folders are unreachable by browsing: the generated link never matches
     * the stored value.
     */
    public static function normalizeFolderPath(string $folder): string
    {
        return '/'.trim($folder, '/');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** Files visible to the given user (or public if null). */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if (! $user) {
            return $q->where('visibility', 'public');
        }
        if ($user->isBureau()) {
            return $q; // bureau sees everything
        }

        $tiers = ['public', 'members'];
        if ($user->hasAnyRole(['instructor'])) {
            $tiers[] = 'instructors';
        }
        if ($user->isAuditor()) {
            $tiers[] = 'auditor';
        }

        return $q->whereIn('visibility', $tiers);
    }

    public function scopePublic(Builder $q): Builder
    {
        return $q->where('visibility', 'public');
    }

    public function scopeInFolder(Builder $q, string $folder): Builder
    {
        $canonical = self::normalizeFolderPath($folder);

        return $q->whereIn('folder', array_unique([$canonical, ltrim($canonical, '/')]));
    }

    public function humanSize(): string
    {
        $bytes = $this->size;
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 1).' MB';
    }

    public function hasThumb(): bool
    {
        return str_starts_with($this->mime_type, 'image/') || $this->mime_type === 'application/pdf';
    }

    /** Can the given user manage (upload/delete) files? Bureau + instructors. */
    public static function canManage(?User $user): bool
    {
        return $user && ($user->isBureau() || $user->hasAnyRole(['instructor']));
    }

    /**
     * Files uploaded to an "incoming" folder are raw, unmatched personal
     * documents (licence/medical scans) staged for `incoming:process` to
     * file against the right member — never meant to be member-browsable.
     */
    public static function isIncomingFolder(string $folder): bool
    {
        return stripos($folder, 'incoming') !== false;
    }
}
