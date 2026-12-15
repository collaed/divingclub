<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\LibraryFile;
use App\Models\Season;
use App\Models\Vote;
use App\Models\VoteGroup;
use App\Models\VoteOption;
use App\Models\VoteToken;
use App\Services\MembershipRenewalService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VoteGroupController extends Controller
{
    public function index(): View
    {
        $groups = VoteGroup::withCount(['votes', 'tokens'])->orderByDesc('created_at')->get();

        return view('admin.vote-groups.index', compact('groups'));
    }

    public function create(): View
    {
        return view('admin.vote-groups.form', ['group' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'opens_at' => 'nullable|date',
            'closes_at' => 'nullable|date|after_or_equal:opens_at',
            'questions' => 'required|array|min:1',
            'questions.*.title' => 'required|string|max:255',
            'questions.*.description' => 'nullable|string|max:5000',
            'questions.*.mode' => 'required|in:simple,election',
            'questions.*.num_positions' => 'nullable|integer|min:1|max:20',
            'questions.*.options' => 'required|array|min:2',
            'questions.*.options.*' => 'required|string|max:255',
        ]);

        $group = VoteGroup::create([
            'title' => $v['title'],
            'description' => $v['description'],
            'opens_at' => $v['opens_at'],
            'closes_at' => $v['closes_at'],
            'status' => 'draft',
            'created_by' => auth()->id(),
        ]);

        foreach ($v['questions'] as $q) {
            $vote = Vote::create([
                'vote_group_id' => $group->id,
                'title' => $q['title'],
                'description' => $q['description'] ?? null,
                'mode' => $q['mode'],
                'allow_multiple' => $q['mode'] === 'election',
                'allow_change' => $q['mode'] === 'simple',
                'num_positions' => $q['num_positions'] ?? 1,
                'min_vote_pct' => 50,
                'is_public' => false,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);

            foreach ($q['options'] as $i => $label) {
                if (trim($label) === '') {
                    continue;
                }
                VoteOption::create(['vote_id' => $vote->id, 'label' => trim($label), 'sort_order' => $i]);
            }
        }

        return redirect()->route('admin.vote-groups.show', $group)->with('success', __('Vote group created with :count question(s).', ['count' => count($v['questions'])]));
    }

    public function show(VoteGroup $voteGroup): View
    {
        $voteGroup->load(['votes.options.ballots', 'tokens']);

        return view('admin.vote-groups.show', ['group' => $voteGroup]);
    }

    public function generateTokens(VoteGroup $voteGroup, MembershipRenewalService $renewal): RedirectResponse
    {
        $seasonYear = Season::currentDuesYear($voteGroup->opens_at);
        $users = $renewal->eligibleVoters($seasonYear);

        $created = 0;
        foreach ($users as $user) {
            if (! $voteGroup->tokens()->where('user_id', $user->id)->exists()) {
                VoteToken::create([
                    'vote_group_id' => $voteGroup->id,
                    'user_id' => $user->id,
                    'token' => Str::random(128),
                ]);
                $created++;
            }
        }

        return back()->with('success', __(':count tokens generated.', ['count' => $created]));
    }

    public function sendTokens(VoteGroup $voteGroup): RedirectResponse
    {
        $tokens = $voteGroup->tokens()->with('user.detail', 'user.guardians.detail')->get();
        $sent = 0;

        foreach ($tokens as $voteToken) {
            $user = $voteToken->user;
            if (! $user) {
                continue;
            }

            ['recipient' => $recipient, 'onBehalfOf' => $onBehalfOf] = $user->mailRecipient();
            if (! $recipient || ! $recipient->primary_email) {
                continue;
            }

            $url = route('vote-group.show', $voteToken->token);

            $status = (config('app.staging_mode') && ! config('app.staging_use_smtp')) ? 'staging_captured' : 'queued';

            EmailLog::create([
                'user_id' => $user->id,
                'to_email' => $recipient->primary_email,
                'from_name' => config('mail.from.name'),
                'from_email' => config('mail.from.address'),
                'subject' => $onBehalfOf
                    ? __('Voting link for :name: :title', ['name' => $onBehalfOf->name, 'title' => $voteGroup->title])
                    : __('Your voting link: :title', ['title' => $voteGroup->title]),
                'body' => view('emails.vote-token', ['vote' => $voteGroup, 'url' => $url, 'user' => $recipient, 'onBehalfOf' => $onBehalfOf])->render(),
                'template_slug' => 'vote-group-'.$voteGroup->id,
                'status' => $status,
                'direction' => 'out',
                'authorized' => true,
                'created_at' => now(),
            ]);
            $sent++;
        }

        return back()->with('success', __(':count voting links queued for sending.', ['count' => $sent]));
    }

    /**
     * Record, as a stored document, exactly which members were invited to
     * this campaign — the token roster, not a freshly recomputed eligibility
     * list, so the artefact reflects who was actually sent a voting link
     * even if membership records change afterwards.
     */
    public function exportEligibleVoters(VoteGroup $voteGroup): RedirectResponse
    {
        $tokens = $voteGroup->tokens()->with('user.detail', 'user.status')->get()
            ->sortBy(fn (VoteToken $t): string => mb_strtolower(($t->user?->detail?->last_name ?? '').' '.($t->user?->detail?->first_name ?? '')))
            ->values();

        $seasonYear = Season::currentDuesYear($voteGroup->opens_at);
        $pdf = Pdf::loadView('admin.vote-groups.eligible-voters-pdf', [
            'group' => $voteGroup,
            'tokens' => $tokens,
            'seasonYear' => $seasonYear,
        ])->setPaper('a4', 'portrait');

        $filename = 'liste-electeurs-'.Str::slug($voteGroup->title).'.pdf';
        $path = 'library/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, $pdf->output());

        LibraryFile::create([
            'filename' => basename($path),
            'original_name' => $filename,
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => Storage::disk('local')->size($path),
            'folder' => 'Bureau/AG '.$seasonYear,
            'visibility' => 'bureau',
            'description' => __('Eligible-voter roster for ":title" — :count members invited, cotisation paid for season :year.', ['title' => $voteGroup->title, 'count' => $tokens->count(), 'year' => $seasonYear]),
            'uploaded_by' => auth()->id(),
        ]);

        return back()->with('success', __('Eligible-voter list saved to the Documents library (:folder).', ['folder' => 'Bureau/AG '.$seasonYear]));
    }

    public function open(VoteGroup $voteGroup): RedirectResponse
    {
        $voteGroup->update(['status' => 'open']);
        $voteGroup->votes()->update(['status' => 'open']);

        return back()->with('success', __('Vote group opened.'));
    }

    public function close(VoteGroup $voteGroup): RedirectResponse
    {
        $voteGroup->update(['status' => 'closed']);
        $voteGroup->votes()->update(['status' => 'closed']);

        return back()->with('success', __('Vote group closed.'));
    }
}
