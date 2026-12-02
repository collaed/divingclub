<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginatesFromRequest;
use App\Models\CertificationLevel;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class MembersDirectoryController extends Controller
{
    use PaginatesFromRequest;

    public function directory(Request $request): View|Response
    {
        // Pending-approval accounts must not see other members' details.
        abort_unless(auth()->user()->isConfirmed(), 403);

        // Member-facing directory: former/inactive members are never shown
        // here (this is not a filter that can be turned off — the admin
        // roster is the place to look up former members). Unconditional, so
        // it also can't be bypassed by a crafted status_id in the URL.
        $query = $this->activeMembersQuery()->with(['detail', 'roles', 'certificationLevels']);

        // Text search
        if ($request->filled('search')) {
            $s = $request->search;
            $query->whereHas('detail', fn ($q) => $q->where(function ($w) use ($s): void {
                $w->whereRaw('LOWER(first_name) like ?', ['%'.strtolower($s).'%'])
                    ->orWhereRaw('LOWER(last_name) like ?', ['%'.strtolower($s).'%']);
            }));
        }

        // Instructor filter
        if ($request->filled('instructor')) {
            if ($request->instructor === '1') {
                $query->whereHas('detail', fn ($q) => $q->where('active_instructor', true));
            } else {
                $query->whereHas('detail', fn ($q) => $q->where('active_instructor', false)->orWhereNull('active_instructor'));
            }
        }

        // Age filter: each option is its own "under N" / "18 and over" threshold
        // (not a partition into disjoint brackets) — matches the ages the
        // club's own course levels and badges are gated at.
        if ($request->filled('age') && array_key_exists($request->age, MemberDetail::AGE_CATEGORIES)) {
            $cutoff = now()->subYears(MemberDetail::AGE_CATEGORIES[$request->age])->format('Y-m-d');
            $query->whereHas('detail', fn ($q) => $request->age === 'o18'
                ? $q->where('date_of_birth', '<=', $cutoff)
                : $q->where('date_of_birth', '>', $cutoff));
        }

        // Level filters: match a member's starred (highest) cert in each
        // track, never "any cert ever held" — otherwise an instructor who
        // also holds an old N1 from years ago would show up under a filter
        // for beginners. A member with exactly one unstarred cert in a track
        // counts as that cert (see User::primaryCertification()).
        if ($request->filled('scuba_level_id')) {
            $this->applyLevelFilter($query, (int) $request->scuba_level_id, 'scuba', 'is_primary');
        }
        if ($request->filled('freediving_level_id')) {
            $this->applyLevelFilter($query, (int) $request->freediving_level_id, 'freediving', 'is_primary_freediving');
        }

        // What a member is currently working toward/enrolled in (training_level
        // + training_flags on the profile's Diving tab, plus any free-text
        // note) — all land in the same training_enrollments array, see
        // ProfileController::updateDiving().
        if ($request->filled('pursuing')) {
            $query->whereHas('detail', fn ($q) => $q->whereJsonContains('training_enrollments', $request->string('pursuing')->toString()));
        }

        $sortable = ['last_name', 'adhesion_year'];
        $sort = in_array($request->sort, $sortable) ? $request->sort : 'last_name';
        $dir = $request->dir === 'desc' ? 'desc' : 'asc';

        $query->join('member_details', 'users.id', '=', 'member_details.user_id')
            ->orderBy("member_details.{$sort}", $dir)
            ->select('users.*');

        $members = $query->paginate($this->perPage(50))->withQueryString();

        if ($request->ajax()) {
            return view('members._directory_rows', compact('members'));
        }

        $representedIds = $this->representedLevelIds();

        return view('members.directory', compact('members') + [
            'scubaLevels' => $this->levelOptionsFor('scuba', $representedIds['scuba']),
            'freedivingLevels' => $this->levelOptionsFor('freediving', $representedIds['freediving']),
            'pursuingTags' => $this->representedTrainingTags(),
        ]);
    }

    /**
     * Base query for the member-facing roster: confirmed members only, former/inactive statuses excluded.
     *
     * @return Builder<User>
     */
    private function activeMembersQuery(): Builder
    {
        $inactiveIds = MemberStatus::inactiveIds();

        return User::whereHas('detail', fn ($q) => $q->whereNotNull('first_name'))
            ->where(function ($q) use ($inactiveIds): void {
                $q->whereNull('status_id')->orWhereNotIn('status_id', $inactiveIds->all());
            });
    }

    /**
     * The certification level ids actually displayed for someone in the
     * active member list right now (same resolution as the row's own
     * star/fallback display), per track — so the filter dropdowns never
     * offer a level nobody currently shows under.
     *
     * @return array{scuba: list<int>, freediving: list<int>}
     */
    private function representedLevelIds(): array
    {
        $members = $this->activeMembersQuery()->with('certificationLevels')->get();

        return [
            'scuba' => $members->map(fn (User $u) => $u->primaryCertification()?->id)->filter()->unique()->values()->all(),
            'freediving' => $members->map(fn (User $u) => $u->primaryFreedivingCertification()?->id)->filter()->unique()->values()->all(),
        ];
    }

    /**
     * Matches a member if their starred (or, with nothing starred and only
     * one eligible cert, their one) cert in this track is exactly $levelId.
     */
    private function applyLevelFilter(Builder $query, int $levelId, string $discipline, string $starColumn): void
    {
        $trackConstraint = function (Builder $q) use ($discipline): void {
            $q->where('discipline', $discipline);
            if ($discipline === 'scuba') {
                $q->where('category', '!=', 'specialty');
            }
        };

        $query->where(function (Builder $outer) use ($levelId, $trackConstraint, $starColumn): void {
            $outer->whereHas('certificationLevels', function (Builder $q) use ($levelId, $starColumn): void {
                $q->where('certification_levels.id', $levelId)->where('user_certification_levels.'.$starColumn, true);
            })->orWhere(function (Builder $fallback) use ($levelId, $trackConstraint): void {
                $fallback->whereHas('certificationLevels', $trackConstraint, '=', 1)
                    ->whereHas('certificationLevels', function (Builder $q) use ($levelId, $trackConstraint): void {
                        $trackConstraint($q);
                        $q->where('certification_levels.id', $levelId);
                    });
            });
        });
    }

    /**
     * Distinct training_enrollments values currently in use by an active
     * member — same "don't offer an option nobody shows under" philosophy
     * as levelOptionsFor(). Mixes the controlled N1-3/RIFAP/NITROX/QUALIFS
     * vocabulary with whatever free text members/instructors have typed in
     * (e.g. "Initiateur", "Dry suit") — see ProfileController::updateDiving().
     *
     * @return list<string>
     */
    private function representedTrainingTags(): array
    {
        return $this->activeMembersQuery()->with('detail')->get()
            ->flatMap(fn (User $u) => $u->detail?->training_enrollments ?? [])
            ->filter()
            ->unique()
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values()
            ->all();
    }

    /**
     * Certification levels for one track, grouped by federation acronym, for
     * the filter dropdowns — restricted to $levelIds (the levels actually
     * represented in the current active member list).
     *
     * @param  list<int>  $levelIds
     */
    private function levelOptionsFor(string $discipline, array $levelIds): Collection
    {
        $query = CertificationLevel::where('discipline', $discipline)->whereIn('id', $levelIds)->with('federation');
        if ($discipline === 'scuba') {
            $query->where('category', '!=', 'specialty');
        }

        return $query->get()
            ->sortBy('rank')
            ->groupBy(fn (CertificationLevel $l) => $l->federation?->acronym ?? '—')
            ->sortKeys();
    }

    public function trombinoscope(): View
    {
        abort_unless(auth()->user()->isConfirmed(), 403);

        $inactiveIds = MemberStatus::inactiveIds();

        $members = User::with('detail')
            ->whereHas('detail', fn ($q) => $q->whereNotNull('avatar_path')->whereNotNull('first_name'))
            ->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', $inactiveIds->all()))
            ->get()
            ->sortBy(fn ($u) => $u->detail?->last_name);

        $viewerHasPhoto = auth()->user()->detail?->avatar_path;

        return view('members.trombinoscope', compact('members', 'viewerHasPhoto'));
    }
}
