<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Deletes/anonymizes a member's personal data for GDPR purposes. Used both
 * by the member-initiated erasure flow (GdprController) and the automated
 * retention-expiry purge (PurgeExpiredMemberData) — same outcome either way,
 * only the audit-log action and actor differ.
 */
class GdprErasureService
{
    public function erase(User $user, string $action, ?int $actorId = null, ?string $ip = null, ?string $userAgent = null): void
    {
        foreach ($user->documents as $doc) {
            Storage::disk('local')->delete($doc->file_path);
        }
        $user->documents()->delete();

        // Legacy medical certificates predate the documents table: they live in
        // private/medical/ as LASTNAME_Firstname.<ext> with no DB row, so the
        // loop above misses them. Match on both name parts (folded) — read the
        // name before the anonymisation block below runs.
        $this->deleteLegacyMedicalFiles($user->detail?->first_name, $user->detail?->last_name);

        if ($user->detail?->avatar_path) {
            Storage::disk('public')->delete($user->detail->avatar_path);
        }

        $user->detail?->update([
            'first_name' => 'ERASED', 'last_name' => 'ERASED', 'birth_name' => null,
            'phone_private' => null, 'phone_office' => null, 'phone_mobile' => null,
            'date_of_birth' => null, 'place_of_birth' => null,
            'address_line1' => null, 'address_line2' => null, 'city' => null, 'postal_code' => null,
            'emergency_contact_name' => null, 'emergency_contact_phone' => null,
            'avatar_path' => null,
        ]);

        $user->update(['primary_email' => "erased-{$user->id}@erased.local", 'password' => null, 'username' => null]);
        $user->emails()->delete();
        $user->socialAccounts()->delete();

        AuditLog::create([
            'user_id' => $actorId,
            'action' => $action,
            'model_type' => User::class,
            'model_id' => $user->id,
            'new_values' => ['erased_at' => now()->toIso8601String()],
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        // Soft-delete so the erased account drops out of the normal member
        // list entirely — bureau_master can still find and permanently purge
        // it via the admin Members list's "Show erased" toggle. Not touching
        // MemberDetail: member_details.user_id already cascades on delete,
        // and leaving it un-trashed keeps $user->detail readable afterward.
        $user->delete();
    }

    /**
     * Remove untracked legacy medical certificates for a member. Files are named
     * LASTNAME_Firstname.<ext> (optionally in a per-member sub-directory). Both
     * name parts must fold-match so a shared surname alone never deletes another
     * member's certificate.
     */
    private function deleteLegacyMedicalFiles(?string $firstName, ?string $lastName): void
    {
        if (! $firstName || ! $lastName) {
            return;
        }

        $dir = storage_path('app/private/medical');
        if (! is_dir($dir)) {
            return;
        }

        $fold = fn (string $v): string => strtoupper(trim(Str::ascii($v)));
        $wantLast = $fold($lastName);
        $wantFirst = $fold($firstName);

        $candidates = array_merge(glob("{$dir}/*") ?: [], glob("{$dir}/*/*") ?: []);
        foreach ($candidates as $file) {
            if (! is_file($file)) {
                continue;
            }
            $parts = explode('_', pathinfo($file, PATHINFO_FILENAME), 2);
            if (count($parts) !== 2) {
                continue;
            }
            if ($fold($parts[0]) === $wantLast && $fold($parts[1]) === $wantFirst) {
                @unlink($file);
            }
        }
    }
}
