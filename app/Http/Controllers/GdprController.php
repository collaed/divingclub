<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GdprConsent;
use App\Services\GdprErasureService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GdprController extends Controller
{
    public function consents(): JsonResponse|RedirectResponse|View
    {
        $consents = auth()->user()->gdprConsents()->get()->keyBy('consent_type');

        return view('gdpr.consents', compact('consents'));
    }

    public function updateConsent(Request $request): JsonResponse|RedirectResponse|View
    {
        $request->validate(['consent_type' => 'required|in:data_processing,marketing,photo_publication']);
        $granted = $request->boolean('granted');

        GdprConsent::updateOrCreate(
            ['user_id' => auth()->id(), 'consent_type' => $request->consent_type],
            [
                'granted' => $granted,
                'granted_at' => $granted ? now() : null,
                'revoked_at' => $granted ? null : now(),
            ]
        );

        return back()->with('success', __('Consent updated.'));
    }

    public function exportData(): JsonResponse|RedirectResponse|View
    {
        $user = auth()->user();
        $user->load(['detail', 'emails', 'licences', 'documents', 'gdprConsents', 'eventRegistrations.event', 'paymentsExpected']);

        $data = [
            'user' => $user->only(['id', 'username', 'primary_email', 'created_at']),
            'detail' => $user->detail?->toArray(),
            'emails' => $user->emails->toArray(),
            'licences' => $user->licences->toArray(),
            'documents' => $user->documents->map(fn ($d) => $d->only(['category', 'original_filename', 'date_established', 'created_at']))->toArray(),
            'consents' => $user->gdprConsents->toArray(),
            'event_registrations' => $user->eventRegistrations->map(fn ($r): array => [
                'event' => $r->event?->title,
                'event_date' => $r->event?->event_date?->format('Y-m-d'),
                'status' => $r->status,
                'registered_at' => $r->created_at?->toIso8601String(),
            ])->toArray(),
            'payments' => $user->paymentsExpected->map(fn ($p) => $p->only(['type', 'season_year', 'amount_due', 'amount_paid', 'status', 'communication']))->toArray(),
            'exported_at' => now()->toIso8601String(),
        ];

        $filename = "gdpr-export-{$user->id}-".now()->format('Ymd').'.json';

        return response()->json($data)->header('Content-Disposition', "attachment; filename={$filename}");
    }

    public function requestErasure(): RedirectResponse|View
    {
        return view('gdpr.erasure-confirm');
    }

    public function confirmErasure(Request $request, GdprErasureService $erasure): RedirectResponse
    {
        $user = auth()->user();

        // A socialite-only account has no password to confirm with — the
        // "I understand" checkbox is the only confirmation it can give.
        $request->validate([
            'confirm' => 'required|accepted',
            'password' => $user->password ? 'required|current_password' : 'nullable',
        ]);

        $erasure->erase($user, action: 'gdpr_erasure', actorId: $user->id, ip: $request->ip(), userAgent: $request->userAgent());

        auth()->logout();

        return redirect('/')->with('success', __('Your data has been erased.'));
    }
}
