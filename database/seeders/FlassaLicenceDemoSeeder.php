<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberLicence;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Entirely fictional FLASSA-licence + medical-cert-compliance dataset, for
 * demoing/testing the "licence import updates medical cert expiry" flow
 * (see RenewalController, MembershipRenewalService) without needing any
 * real club data. Replaces a one-off script that used to hard-code real
 * members' names and personal emails (it matched an actual spreadsheet
 * against real users to run once in production — not a reusable fixture,
 * so it's gone rather than "mocked", see git history if the original
 * real-data import logic is ever needed again).
 *
 * All names/emails below are invented; any resemblance to a real person is
 * coincidental. Every email uses the @sample.eu convention established by
 * SampleDataSeeder so these records are unmistakably fake, never real.
 */
class FlassaLicenceDemoSeeder extends Seeder
{
    private const FIRST_NAMES = [
        'Alex', 'Bianca', 'Corin', 'Daniela', 'Emil', 'Fiona', 'Gaston', 'Helene',
        'Ivo', 'Julia', 'Kasimir', 'Lena', 'Milo', 'Nadia', 'Oskar', 'Petra',
        'Quentin', 'Rosa', 'Stian', 'Tanja',
    ];

    private const LAST_NAMES = [
        'Weiler', 'Brandt', 'Costa', 'Dumont', 'Esch', 'Falk', 'Grober', 'Hirsch',
        'Ianov', 'Jost', 'Kessler', 'Lanners', 'Molitor', 'Noesen', 'Orban', 'Pirard',
        'Quirin', 'Reuter', 'Scholl', 'Trausch',
    ];

    public function run(): void
    {
        $flassa = Federation::firstOrCreate(
            ['acronym' => 'FLASSA'],
            ['full_name' => 'Fédération Luxembourgeoise des Activités Subaquatiques et de Sauvetage']
        );
        $memberRole = Role::where('slug', 'member')->first();

        $created = 0;
        $licNumber = 600;

        foreach (self::FIRST_NAMES as $fi => $first) {
            foreach (self::LAST_NAMES as $li => $last) {
                // 20x20 would be 400 records — plenty more than the ~61 this
                // replaces, without needing it exhaustive; skip most pairs
                // on a simple deterministic pattern so the roster stays a
                // manageable, clearly-synthetic size (~80 records).
                if (($fi + $li) % 5 !== 0) {
                    continue;
                }

                $email = mb_strtolower($first).'.'.mb_strtolower($last).'@sample.eu';
                $minor = $created % 9 === 0;
                $nonValable = ! $minor && $created % 7 === 0;
                $licNumber++;

                $user = User::firstOrNew(['primary_email' => $email]);
                if (! $user->exists) {
                    $user->fill([
                        'password' => bcrypt('password'),
                        'role_id' => $memberRole?->id,
                        'status_id' => 1,
                        'email_verified_at' => now(),
                    ])->save();
                }
                MemberDetail::updateOrCreate(['user_id' => $user->id], [
                    'first_name' => $first, 'last_name' => $last,
                    'date_of_birth' => $minor ? now()->subYears(14)->toDateString() : now()->subYears(35 + $created % 30)->toDateString(),
                ]);

                if (! $nonValable) {
                    MemberLicence::updateOrCreate(
                        ['user_id' => $user->id, 'federation_id' => $flassa->id],
                        ['licence_number' => 'LS-'.$licNumber, 'season' => '2025-2026']
                    );
                }

                $certDate = now()->subMonths($created % 6 + 1);
                Document::updateOrCreate(
                    ['user_id' => $user->id, 'category' => 'medical', 'is_current' => true],
                    [
                        'cert_type' => 'medical_general',
                        'file_path' => 'documents/demo/flassa-placeholder.pdf',
                        'original_filename' => 'certificat_medical.pdf',
                        'mime_type' => 'application/pdf',
                        'size_bytes' => 10240,
                        'date_established' => $certDate->toDateString(),
                        'expiry_date' => $certDate->copy()->addYear()->toDateString(),
                        'is_compliant' => ! $nonValable,
                        'is_verified' => ! $nonValable,
                        'compliance_notes' => $nonValable
                            ? 'FLASSA: non valable — mauvais formulaire (demo data)'
                            : 'FLASSA licence LS-'.$licNumber.', valid until '.$certDate->copy()->addYear()->toDateString(),
                    ]
                );

                $created++;
            }
        }

        $this->command->info("FLASSA demo dataset: {$created} fictional members created/updated.");
    }
}
