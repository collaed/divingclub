<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\PaginatesFromRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFeeComponentRequest;
use App\Http\Requests\UpdateFeeComponentRequest;
use App\Models\BankTransaction;
use App\Models\LedgerTag;
use App\Models\MembershipFeeComponent;
use App\Models\MemberStatus;
use App\Models\PaymentExpected;
use App\Models\UnresolvedPaymentShare;
use App\Models\User;
use App\Services\BankReconciliationService;
use App\Services\FeeCalculationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PaymentController extends Controller
{
    use PaginatesFromRequest;

    public function index(Request $request): RedirectResponse|View
    {
        $amountMin = $request->filled('amount_min') ? (float) $request->input('amount_min') : null;
        $amountMax = $request->filled('amount_max') ? (float) $request->input('amount_max') : null;

        $query = PaymentExpected::with('user.detail')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('search'), fn ($q, $s) => $q->where(function ($w) use ($s): void {
                $w->where('communication', 'ILIKE', "%{$s}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('primary_email', 'ILIKE', "%{$s}%")
                        ->orWhereHas('detail', fn ($dq) => $dq->where('last_name', 'ILIKE', "%{$s}%")
                            ->orWhere('first_name', 'ILIKE', "%{$s}%")));
            }))
            ->when($amountMin !== null, fn ($q) => $q->where('amount_due', '>=', $amountMin))
            ->when($amountMax !== null, fn ($q) => $q->where('amount_due', '<=', $amountMax));

        $sortable = ['created_at', 'amount_due', 'amount_paid', 'status', 'type'];
        $sort = in_array($request->input('sort'), $sortable) ? $request->input('sort') : 'created_at';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        $payments = $query->orderBy($sort, $dir)->paginate($this->perPage(30))->withQueryString();
        $components = MembershipFeeComponent::orderBy('sort_order')->get();

        return view('admin.payments.index', compact('payments', 'components', 'amountMin', 'amountMax'));
    }

    public function components(): RedirectResponse|View
    {
        $components = MembershipFeeComponent::orderBy('sort_order')->get();

        return view('admin.payments.components', compact('components'));
    }

    public function storeComponent(StoreFeeComponentRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $v['is_base'] = $request->boolean('is_base');
        $v['is_optional'] = $request->boolean('is_optional');
        $v['prorata_eligible'] = $request->boolean('prorata_eligible');
        MembershipFeeComponent::create($v);

        return back()->with('success', __('Component added.'));
    }

    /**
     * Inline AJAX auto-save of a single component's editable fields. Returns
     * JSON for AJAX requests and redirects for non-AJAX (graceful degradation).
     */
    public function updateComponent(UpdateFeeComponentRequest $request, MembershipFeeComponent $component): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        // Empty-string selects/inputs mean "clear the field" (nullable columns).
        foreach (['taper_below_age', 'taper_ratio', 'age_anchor_date'] as $nullable) {
            if ($request->has($nullable) && $request->input($nullable) === '') {
                $data[$nullable] = null;
            }
        }

        foreach (['is_base', 'is_optional', 'prorata_eligible'] as $bool) {
            if ($request->has($bool)) {
                $data[$bool] = $request->boolean($bool);
            }
        }

        $component->update($data);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'component' => $component->fresh()]);
        }

        return back()->with('success', __('Component updated.'));
    }

    public function destroyComponent(MembershipFeeComponent $component): RedirectResponse|View
    {
        $component->delete();

        return back()->with('success', __('Component removed.'));
    }

    public function calculateFee(Request $request, User $user): RedirectResponse|View
    {
        $calc = app(FeeCalculationService::class)->calculate($user, $request->get('season', date('Y')), $request->get('optionals', []));

        return back()->with('success', __('Fee: €:amount — :comm', ['amount' => number_format((float) $calc['amount_due'], 2), 'comm' => $calc['communication']]));
    }

    public function generateFee(Request $request, User $user): RedirectResponse|View
    {
        $pe = app(FeeCalculationService::class)->createPaymentExpected($user, $request->get('season', date('Y')), $request->get('optionals', []));

        return back()->with('success', __('Payment expected created: €:amount', ['amount' => number_format((float) $pe->amount_due, 2)]));
    }

    public function generateBulkFees(Request $request): RedirectResponse|View
    {
        $season = $request->get('season', date('Y'));
        $svc = app(FeeCalculationService::class);

        // Billable this season: current status (not lapsed), excluding
        // honoraire members, who are exempt from cotisation for life.
        $users = User::where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', MemberStatus::inactiveIds()->all()))
            ->whereDoesntHave('status', fn ($q) => $q->where('slug', 'honoraire'))
            ->whereDoesntHave('paymentsExpected', fn ($q) => $q->where('type', 'membership')->where('season_year', $season))
            ->get();

        $count = 0;
        foreach ($users as $user) {
            $svc->createPaymentExpected($user, $season);
            $count++;
        }

        return back()->with('success', __(':count membership fees generated for season :season.', ['count' => $count, 'season' => $season]));
    }

    public function adjustComponents(Request $request, PaymentExpected $payment): RedirectResponse|View
    {
        $request->validate([
            'components' => 'required|array',
            'components.*.label' => 'required|string|max:255',
            'components.*.amount' => 'required|numeric|min:0',
        ]);

        $components = $request->components;
        $total = collect($components)->sum('amount');

        $payment->update([
            'components' => $components,
            'amount_due' => round($total, 2),
        ]);

        return back()->with('success', __('Components adjusted. New total: €:amount', ['amount' => number_format((float) $total, 2)]));
    }

    // Bank reconciliation
    public function reconciliation(Request $request): RedirectResponse|View
    {
        $svc = app(BankReconciliationService::class);
        $tagFilter = $request->filled('tag') ? $request->string('tag')->toString() : null;

        $query = BankTransaction::with('matchedPayment.user.detail')->orderByDesc('transaction_date');
        if ($tagFilter !== null) {
            $ids = $svc->bankTransactionIdsForTag($tagFilter === '__untagged' ? null : $tagFilter);
            $query = $request->boolean('exclude') ? $query->whereNotIn('id', $ids) : $query->whereIn('id', $ids);
        }

        $transactions = $query->paginate(50)->withQueryString();
        $summary = [
            'unmatched' => BankTransaction::where('status', 'unmatched')->count(),
            'suggested' => BankTransaction::where('status', 'suggested')->count(),
            'partially_assigned' => BankTransaction::where('status', 'partially_assigned')->count(),
            'confirmed' => BankTransaction::where('status', 'confirmed')->count(),
        ];
        // The Ledger (its own independent bookkeeping table) may already have
        // classified this same line from the same statement upload — surfaced
        // here so a line already tagged e.g. "extras" or "trip_balance" isn't
        // mistaken for an unresolved membership payment.
        $ledgerTags = $svc->linkedLedgerTags(collect($transactions->items()));
        $ledgerTagOptions = LedgerTag::where('kind', LedgerTag::KIND_FIXED)->orderBy('sort_order')->get();

        return view('admin.payments.reconciliation', compact('transactions', 'summary', 'ledgerTags', 'ledgerTagOptions', 'tagFilter'));
    }

    public function importStatement(Request $request): RedirectResponse
    {
        $request->validate([
            'statement' => 'required_without_all:statement_pdf,statement_xlsx|nullable|string|max:200000',
            'statement_pdf' => 'required_without_all:statement,statement_xlsx|nullable|file|mimes:pdf|max:10240',
            'statement_xlsx' => 'required_without_all:statement,statement_pdf|nullable|file|mimes:xlsx|max:10240',
            'statement_ref' => 'nullable|string|max:100',
        ]);

        $svc = app(BankReconciliationService::class);

        if ($request->hasFile('statement_xlsx')) {
            $path = $request->file('statement_xlsx')->store('bank-statements', 'local');
            Log::info('Bank reconciliation import started (Excel)', ['original_name' => $request->file('statement_xlsx')->getClientOriginalName(), 'statement_ref' => $request->statement_ref]);
            $result = $svc->parseXlsxStatement(Storage::disk('local')->path($path), $request->statement_ref);
            Log::info('Bank reconciliation import finished (Excel)', ['count' => count($result['transactions']), 'duplicates' => $result['duplicates']]);

            return back()->with('success', __(':count transactions imported from Excel, :duplicates already known.', [
                'count' => count($result['transactions']),
                'duplicates' => $result['duplicates'],
            ]));
        }

        if ($request->hasFile('statement_pdf')) {
            $path = $request->file('statement_pdf')->store('bank-statements', 'local');
            Log::info('Bank reconciliation import started (PDF)', ['original_name' => $request->file('statement_pdf')->getClientOriginalName(), 'statement_ref' => $request->statement_ref]);
            $result = $svc->parsePdfStatement(Storage::disk('local')->path($path), $request->statement_ref);
            Log::info('Bank reconciliation import finished (PDF)', ['count' => count($result['transactions']), 'pages' => $result['page_count']]);

            return back()->with('success', __(':count transactions imported from PDF (:pages pages).', [
                'count' => count($result['transactions']),
                'pages' => $result['page_count'],
            ]));
        }

        $txs = $svc->parseStatement($request->statement);
        Log::info('Bank reconciliation import finished (pasted text)', ['count' => count($txs)]);

        return back()->with('success', __(':count transactions imported.', ['count' => count($txs)]));
    }

    public function suggestMatches(): RedirectResponse
    {
        $svc = app(BankReconciliationService::class);
        $ruleMatches = $svc->suggestMatches();
        // Whatever the rule-based pass couldn't resolve (typos, abbreviated
        // or missing references) goes to Cloudflare Workers AI — still only
        // ever "suggested", never auto-confirmed.
        $aiMatches = $svc->aiMatchRemaining();

        return back()->with('success', __(':count matches suggested (:rule by rule, :ai by AI) — please review and confirm.', [
            'count' => count($ruleMatches) + count($aiMatches),
            'rule' => count($ruleMatches),
            'ai' => count($aiMatches),
        ]));
    }

    public function confirmMatch(BankTransaction $transaction): RedirectResponse
    {
        $confirmed = app(BankReconciliationService::class)->confirmMatch($transaction);

        if (! $confirmed) {
            return back()->with('warning', __('Nothing changed — this payment was already settled elsewhere. Review this transaction manually.'));
        }

        return back()->with('success', __('Match confirmed.'));
    }

    public function ignoreTransaction(BankTransaction $transaction): RedirectResponse
    {
        $transaction->update(['status' => 'ignored']);

        return back()->with('success', __('Transaction ignored.'));
    }

    /**
     * Undo a confirmed match — for when reconciliation (manual or auto)
     * attributed the money to the wrong person's due. The transaction goes
     * back to unmatched so it can be relinked correctly; see
     * BankReconciliationService::unlinkMatch() for exactly what gets
     * reverted on the payment it was wrongly matched to.
     */
    public function unlinkMatch(BankTransaction $transaction): RedirectResponse
    {
        abort_unless($transaction->status === 'confirmed', 404);

        app(BankReconciliationService::class)->unlinkMatch($transaction);

        return back()->with('success', __('Match unlinked — the transaction is unmatched again.'));
    }

    /** Create the missing PaymentExpected for a member who paid without committing first, and confirm it — only when the derived price cleanly matches what they paid. */
    public function backfillFromTransaction(BankTransaction $transaction): RedirectResponse
    {
        $svc = app(BankReconciliationService::class);
        $proposal = $svc->proposeBackfill($transaction);

        if (! $proposal || ! $proposal['clean_match']) {
            return back()->with('error', __('No clean match for this payment — resolve it manually.'));
        }

        $svc->createAndConfirmBackfill($transaction, $proposal);

        return back()->with('success', __('Payment recorded and confirmed.'));
    }

    /**
     * Same idea as backfillFromTransaction(), but for a family's lump-sum
     * payment covering several members' cotisations at once (see
     * BankReconciliationService::proposeFamilyBackfill()). The candidate is
     * never trusted from the client — only its index into a freshly
     * recomputed proposal, same pattern as the single-member path trusting
     * nothing but a server-side re-derivation.
     */
    public function backfillFamilyMatch(Request $request, BankTransaction $transaction): RedirectResponse
    {
        $svc = app(BankReconciliationService::class);
        $proposal = $svc->proposeFamilyBackfill($transaction);
        $index = (int) $request->input('candidate_index', 0);

        if (! $proposal || ! isset($proposal['candidates'][$index])) {
            return back()->with('error', __('This proposal is no longer valid — refresh and try again.'));
        }

        $svc->createAndConfirmFamilyBackfill($transaction, $proposal['candidates'][$index]);

        return back()->with('success', __('Family payment recorded and confirmed.'));
    }

    /**
     * Manual version of the above for people who aren't a registered
     * family_id group — pick whoever this lump sum actually covers and
     * type each one's share. The shares must add up to the transaction's
     * own amount; nothing here is auto-matched or auto-computed.
     */
    public function splitPayment(Request $request, BankTransaction $transaction): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['nullable', 'integer', 'exists:users,id'],
            'unresolved_names' => ['array'],
            'unresolved_names.*' => ['nullable', 'string', 'max:255'],
            'amounts' => ['required', 'array', 'min:1'],
            'amounts.*' => ['required', 'numeric', 'min:0.01'],
            'pending_amount' => ['nullable', 'numeric', 'min:0.01'],
            'pending_note' => ['required_with:pending_amount', 'nullable', 'string', 'max:255'],
        ]);

        if (count($validated['user_ids']) !== count($validated['amounts'])) {
            return $this->splitResponse($request, false, __('Something went wrong submitting the form — please try again.'));
        }

        $resolvedIds = array_values(array_filter($validated['user_ids']));
        if (count($resolvedIds) !== count(array_unique($resolvedIds))) {
            return $this->splitResponse($request, false, __('The same member is in the split more than once.'));
        }

        $pendingAmount = isset($validated['pending_amount']) ? (float) $validated['pending_amount'] : null;
        if ($pendingAmount !== null && ! $request->boolean('pending_confirmed')) {
            return $this->splitResponse($request, false, __('Confirm you are aware the pending share is not linked to a member account yet.'));
        }

        $users = User::whereIn('id', $resolvedIds)->get()->keyBy('id');
        $rows = [];
        foreach ($validated['user_ids'] as $i => $userId) {
            if ($userId) {
                $rows[] = ['user' => $users[$userId], 'name' => null, 'amount' => (float) $validated['amounts'][$i]];

                continue;
            }

            $name = trim((string) ($validated['unresolved_names'][$i] ?? ''));
            if ($name === '') {
                return $this->splitResponse($request, false, __('Row :row needs either an existing member or a name for someone without a profile yet.', ['row' => $i + 1]));
            }
            $rows[] = ['user' => null, 'name' => $name, 'amount' => (float) $validated['amounts'][$i]];
        }

        // Locked for the whole read-check-write: two near-simultaneous
        // submits against the same transaction (double-click, two open
        // tabs) must not both pass the status check before either writes —
        // that would double-confirm/double-split the same bank transfer.
        return DB::transaction(function () use ($request, $transaction, $rows, $validated, $pendingAmount): RedirectResponse|JsonResponse {
            /** @var BankTransaction $locked */
            $locked = BankTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            abort_if($locked->status === 'confirmed', 403);

            // Resuming an already-partially-assigned transaction: the amount
            // still to account for is what was left pending last time, not
            // the transaction's full amount (already accounted for by the
            // earlier split).
            $target = $locked->status === 'partially_assigned' ? (float) $locked->pending_amount : (float) $locked->amount;
            $total = array_sum($validated['amounts']) + ($pendingAmount ?? 0.0);
            if (abs($total - $target) > 0.01) {
                return $this->splitResponse($request, false, __('The shares (€:total) don\'t add up to the amount still to account for (€:amount).', [
                    'total' => number_format($total, 2, ',', ' '),
                    'amount' => number_format($target, 2, ',', ' '),
                ]));
            }

            app(BankReconciliationService::class)->splitAcrossMembers($locked, $rows, $pendingAmount, $validated['pending_note'] ?? null);

            $hasUnresolvedRows = collect($rows)->contains(fn (array $row): bool => $row['user'] === null);

            return $this->splitResponse($request, true, ($pendingAmount !== null || $hasUnresolvedRows)
                ? __('Payment split across :count people — some shares still need a profile or are otherwise pending.', ['count' => count($rows)])
                : __('Payment split across :count people and confirmed.', ['count' => count($rows)]));
        });
    }

    /**
     * The split form stays on the page and posts via AJAX (see
     * .kiro/steering/in-place-ajax.md) so a validation failure — most
     * commonly the pending-share checkbox not ticked — never wipes what the
     * bureau already typed into the row/amount fields.
     */
    private function splitResponse(Request $request, bool $ok, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /**
     * Named shares earmarked during a split for someone without a member
     * profile yet (e.g. a child brought to the pool) — a worklist so they
     * get credited as soon as a profile exists, instead of being forgotten
     * in an old bank statement.
     */
    public function unresolvedShares(): View
    {
        $shares = UnresolvedPaymentShare::whereNull('matched_user_id')
            ->with('bankTransaction')
            ->orderByDesc('created_at')
            ->get();

        $allMembers = User::with('detail')->whereHas('detail')->get()
            ->sortBy(fn (User $u): string => mb_strtolower(($u->detail?->last_name ?? '').' '.($u->detail?->first_name ?? '')))
            ->values();

        return view('admin.payments.unresolved-shares', compact('shares', 'allMembers'));
    }

    public function linkUnresolvedShare(Request $request, UnresolvedPaymentShare $share): RedirectResponse
    {
        abort_if($share->matched_user_id !== null, 404);

        $validated = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $user = User::findOrFail($validated['user_id']);

        app(BankReconciliationService::class)->creditUnresolvedShare($share, $user);

        return back()->with('success', __('Share credited to :name.', ['name' => $user->name]));
    }

    /**
     * Full, untruncated view of one transaction — the list only shows the
     * first 40 characters of its communication — plus a member search to
     * link it to a different pending due than the one it was suggested
     * against, or to one at all when nothing was suggested.
     */
    public function showTransaction(Request $request, BankTransaction $transaction): View
    {
        $transaction->load('matchedPayment.user.detail', 'confirmedByUser', 'splitPayments.user.detail');

        $search = trim((string) $request->get('q', ''));
        $like = config('database.default') === 'pgsql' ? 'ilike' : 'like';

        $candidates = PaymentExpected::whereIn('status', ['pending', 'partial'])
            ->with('user.detail')
            ->when($search !== '', function ($q) use ($search, $like): void {
                $q->where(function ($q2) use ($search, $like): void {
                    $q2->orWhere('communication', $like, "%{$search}%")
                        ->orWhereHas('user.detail', function ($q3) use ($search, $like): void {
                            $q3->where('first_name', $like, "%{$search}%")->orWhere('last_name', $like, "%{$search}%");
                        });
                });
            })
            ->orderByRaw('ABS(amount_due - ?) ASC', [$transaction->amount])
            ->limit(20)
            ->get();

        // For when the member is recognized by sight but has no pending due
        // to search above against (first season payment, already paid some
        // other way, ...) — covers the whole membership, not just candidates.
        $allMembers = User::with('detail')->whereHas('detail')->get()->sortBy(fn (User $u): string => mb_strtolower(($u->detail?->last_name ?? '').' '.($u->detail?->first_name ?? '')))->values();

        // Dues already paid through another path (typically Renewals)
        // never show up in $candidates above — this is the only way back
        // to connect such a transaction for the record, see
        // linkToSettledPayment().
        $settledCandidates = PaymentExpected::where('status', 'paid')
            ->with('user.detail')
            ->when($search !== '', function ($q) use ($search, $like): void {
                $q->where(function ($q2) use ($search, $like): void {
                    $q2->orWhere('communication', $like, "%{$search}%")
                        ->orWhereHas('user.detail', function ($q3) use ($search, $like): void {
                            $q3->where('first_name', $like, "%{$search}%")->orWhere('last_name', $like, "%{$search}%");
                        });
                });
            })
            ->orderByRaw('ABS(amount_paid - ?) ASC', [$transaction->amount])
            ->limit(10)
            ->get();

        return view('admin.payments.transaction-show', compact('transaction', 'candidates', 'search', 'allMembers', 'settledCandidates'));
    }

    /**
     * The bureau recognizes who this is even though no reference/name match
     * or pending due was found. Remembers the account/name for next time
     * regardless of outcome, and — only when the derived season fee cleanly
     * matches what was paid — creates and confirms the payment outright.
     */
    public function identifyCounterparty(Request $request, BankTransaction $transaction): RedirectResponse
    {
        if ($transaction->status === 'confirmed') {
            return back()->with('error', __('This transaction is already confirmed and can no longer be relinked.'));
        }

        $request->validate(['user_id' => 'required|exists:users,id']);
        $user = User::findOrFail($request->integer('user_id'));

        $svc = app(BankReconciliationService::class);
        $svc->learnCounterparty($transaction, $user);
        $proposal = $svc->proposeBackfillForUser($transaction, $user);

        if ($proposal['clean_match']) {
            $svc->createAndConfirmBackfill($transaction, $proposal);

            return redirect()->route('admin.payments.transactions.show', $transaction)
                ->with('success', __('Linked to :name — created and confirmed.', ['name' => $user->name]));
        }

        $message = $transaction->counterparty
            ? __('Remembered — this account/name is now linked to :name for next time. The amount doesn\'t match a season fee though, so link it to a specific due below or resolve it manually.', ['name' => $user->name])
            : __('Looks like :name, but this transaction has no counterparty account/name on file — there\'s nothing to remember for next time. The amount also doesn\'t match a season fee, so link it to a specific due below or resolve it manually.', ['name' => $user->name]);

        return redirect()->route('admin.payments.transactions.show', $transaction)->with('success', $message);
    }

    /**
     * The due this money was for is already marked paid through another
     * path (most often the Renewals page) — showTransaction()'s normal
     * candidate search only offers pending/partial dues, so without this
     * there is no way back to record the connection once that happens.
     * Purely a bookkeeping link: the payment's amount/status/credit are
     * untouched, only the transaction gets confirmed and the counterparty
     * is remembered for next time.
     */
    public function linkToSettledPayment(Request $request, BankTransaction $transaction): RedirectResponse
    {
        if ($transaction->status === 'confirmed') {
            return back()->with('error', __('This transaction is already confirmed and can no longer be relinked.'));
        }

        $request->validate(['payment_id' => 'required|exists:payment_expected,id']);
        $payment = PaymentExpected::findOrFail($request->integer('payment_id'));

        if ($payment->status !== 'paid') {
            return back()->with('error', __('That due isn\'t paid yet — use the normal link/confirm flow instead.'));
        }

        $transaction->update([
            'matched_payment_id' => $payment->id,
            'match_score' => null,
            'match_reason' => __('Linked to an already-settled due by :name.', ['name' => auth()->user()?->name]),
            'status' => 'confirmed',
            'confirmed_by' => auth()->id(),
        ]);

        if (! $payment->bank_transaction_id) {
            $payment->update(['bank_transaction_id' => $transaction->id]);
        }

        app(BankReconciliationService::class)->learnCounterparty($transaction, $payment->user);

        return redirect()->route('admin.payments.transactions.show', $transaction)
            ->with('success', __(':name\'s due was already settled — linked for the record, nothing else changes.', ['name' => $payment->user?->name]));
    }

    public function manualMatchTransaction(Request $request, BankTransaction $transaction): RedirectResponse
    {
        if ($transaction->status === 'confirmed') {
            return back()->with('error', __('This transaction is already confirmed and can no longer be relinked.'));
        }

        $request->validate(['payment_id' => 'required|exists:payment_expected,id']);

        $transaction->update([
            'matched_payment_id' => $request->integer('payment_id'),
            'match_score' => null,
            'match_reason' => __('Manually linked by :name.', ['name' => auth()->user()?->name]),
            'status' => 'suggested',
        ]);

        return redirect()->route('admin.payments.transactions.show', $transaction)->with('success', __('Linked — review and confirm below.'));
    }
}
