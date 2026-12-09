<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LibraryFile;
use App\Models\ThemeSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * The "auditor" visibility tier (devdocs/documents.md) reuses the same
 * `view finances` permission AuditorController gates on — no new role.
 */
class LibraryVisibilityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_auditor_visibility_file_is_shown_to_a_user_with_view_finances_permission(): void
    {
        $auditor = $this->createMemberUser();
        $auditor->givePermissionTo('view finances');

        LibraryFile::create([
            'filename' => 'ledger.pdf', 'original_name' => 'Annual Ledger.pdf', 'path' => 'library/ledger.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/', 'visibility' => 'auditor',
            'uploaded_by' => $auditor->id,
        ]);

        $this->actingAs($auditor)->get(route('documents.index'))->assertOk()->assertSee('Annual Ledger.pdf');
    }

    public function test_auditor_visibility_file_is_hidden_from_a_plain_member(): void
    {
        $member = $this->createMemberUser();

        LibraryFile::create([
            'filename' => 'ledger.pdf', 'original_name' => 'Annual Ledger.pdf', 'path' => 'library/ledger.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/', 'visibility' => 'auditor',
            'uploaded_by' => $member->id,
        ]);

        $this->actingAs($member)->get(route('documents.index'))->assertOk()->assertDontSee('Annual Ledger.pdf');
    }

    public function test_member_facing_upload_accepts_auditor_visibility(): void
    {
        Storage::fake('local');
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->post(route('documents.upload'), [
            'files' => [UploadedFile::fake()->create('ledger.pdf', 100, 'application/pdf')],
            'folder' => '/',
            'visibility' => 'auditor',
        ])->assertRedirect();

        $this->assertDatabaseHas('library_files', ['original_name' => 'ledger.pdf', 'visibility' => 'auditor']);
    }

    public function test_admin_library_upload_accepts_auditor_visibility(): void
    {
        Storage::fake('local');
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->post(route('admin.library.upload'), [
            'files' => [UploadedFile::fake()->create('ledger.pdf', 100, 'application/pdf')],
            'folder' => '/',
            'visibility' => 'auditor',
        ])->assertRedirect();

        $this->assertDatabaseHas('library_files', ['original_name' => 'ledger.pdf', 'visibility' => 'auditor']);
    }

    public function test_a_folder_with_a_bureau_only_file_shows_the_bureau_badge_to_bureau(): void
    {
        $bureau = $this->createBureauUser();

        LibraryFile::create([
            'filename' => 'a.pdf', 'original_name' => 'Open Minutes.pdf', 'path' => 'library/a.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/Minutes', 'visibility' => 'members',
            'uploaded_by' => $bureau->id,
        ]);
        LibraryFile::create([
            'filename' => 'b.pdf', 'original_name' => 'Secret Minutes.pdf', 'path' => 'library/b.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/Minutes', 'visibility' => 'bureau',
            'uploaded_by' => $bureau->id,
        ]);

        $response = $this->actingAs($bureau)->get(route('admin.library.index'))->assertOk();
        $response->assertSee('Contains '.LibraryFile::visibilityMeta()['bureau']['label'].'-visible files', false);
    }

    public function test_a_folder_with_elevated_content_still_shows_a_badge_to_a_member_who_can_only_see_part_of_it(): void
    {
        $member = $this->createMemberUser();

        LibraryFile::create([
            'filename' => 'a.pdf', 'original_name' => 'Open Minutes.pdf', 'path' => 'library/a.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/Minutes', 'visibility' => 'members',
            'uploaded_by' => $member->id,
        ]);
        LibraryFile::create([
            'filename' => 'b.pdf', 'original_name' => 'Secret Minutes.pdf', 'path' => 'library/b.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/Minutes', 'visibility' => 'bureau',
            'uploaded_by' => $member->id,
        ]);

        $response = $this->actingAs($member)->get(route('documents.index'))->assertOk();
        // The folder is visible (it has a members-visible file) and flagged as
        // holding elevated content, but the bureau-only file itself never leaks.
        $response->assertDontSee('Secret Minutes.pdf');
        $response->assertSee('Contains '.LibraryFile::visibilityMeta()['bureau']['label'].'-visible files', false);
    }

    public function test_a_members_only_folder_still_shows_its_own_tier_badge(): void
    {
        $member = $this->createMemberUser();

        LibraryFile::create([
            'filename' => 'a.pdf', 'original_name' => 'Agenda.pdf', 'path' => 'library/a.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/Agendas', 'visibility' => 'members',
            'uploaded_by' => $member->id,
        ]);

        // Folder-level badges show every tier actually present, including
        // plain "members" — a bureau member filing something needs to know
        // who can already find things in a folder, not just whether it's
        // "restricted" beyond the member/public baseline.
        $this->actingAs($member)->get(route('documents.index'))->assertOk()
            ->assertSee('Contains '.LibraryFile::visibilityMeta()['members']['label'].'-visible files', false);
    }

    public function test_the_folder_tier_badge_icon_still_renders_with_site_icons_turned_off(): void
    {
        ThemeSetting::set('ui_show_icons', '0');
        $member = $this->createMemberUser();

        LibraryFile::create([
            'filename' => 'a.pdf', 'original_name' => 'Agenda.pdf', 'path' => 'library/a.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/Agendas', 'visibility' => 'members',
            'uploaded_by' => $member->id,
        ]);

        // The folder badge carries no text fallback (unlike the per-file
        // visibility select/badge), so it must not be wrapped in @icon() —
        // with icons off, @icon() renders nothing and the badge goes blank.
        $this->actingAs($member)->get(route('documents.index'))->assertOk()
            ->assertSee(LibraryFile::visibilityMeta()['members']['icon'], false);
    }

    public function test_uploading_into_an_incoming_folder_forces_bureau_visibility_on_both_browsers(): void
    {
        Storage::fake('local');
        $bureau = $this->createBureauUser();

        $this->actingAs($bureau)->post(route('documents.upload'), [
            'files' => [UploadedFile::fake()->create('scan1.pdf', 100, 'application/pdf')],
            'folder' => '/incoming', 'visibility' => 'members',
        ])->assertRedirect();
        $this->assertDatabaseHas('library_files', ['original_name' => 'scan1.pdf', 'visibility' => 'bureau']);

        $this->actingAs($bureau)->post(route('admin.library.upload'), [
            'files' => [UploadedFile::fake()->create('scan2.pdf', 100, 'application/pdf')],
            'folder' => '/incoming', 'visibility' => 'public',
        ])->assertRedirect();
        $this->assertDatabaseHas('library_files', ['original_name' => 'scan2.pdf', 'visibility' => 'bureau']);
    }

    public function test_an_unmatched_intake_scan_cannot_be_reopened_to_members_by_editing_it(): void
    {
        $bureau = $this->createBureauUser();

        $file = LibraryFile::create([
            'filename' => 'scan.pdf', 'original_name' => 'ACCADIA Lydija LS-0503.pdf', 'path' => 'library/scan.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => '/incoming', 'visibility' => 'bureau',
            'uploaded_by' => $bureau->id,
        ]);

        $this->actingAs($bureau)->put(route('admin.library.update', $file), [
            'visibility' => 'members', 'folder' => '/incoming',
        ])->assertRedirect();

        $this->assertDatabaseHas('library_files', ['id' => $file->id, 'visibility' => 'bureau']);
    }

    /**
     * Caught live: legacy-imported rows (the Joomla sync, the FileGator
     * import) store `folder` without a leading slash ("Bureau/AG 2025"),
     * but every link the app itself generates uses one ("/Bureau/AG
     * 2025") — browsing into such a folder showed empty even though the
     * files existed. See LibraryFile::scopeInFolder()/normalizeFolderPath().
     */
    public function test_browsing_into_a_legacy_folder_stored_without_a_leading_slash_still_shows_its_files(): void
    {
        $member = $this->createMemberUser();

        LibraryFile::create([
            'filename' => 'ag.pdf', 'original_name' => 'Convocation AG 2025.pdf', 'path' => 'library/ag.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => 'Bureau/AG 2025', 'visibility' => 'members',
            'uploaded_by' => $member->id,
        ]);

        $this->actingAs($member)->get(route('documents.index', ['folder' => '/Bureau/AG 2025']))
            ->assertOk()->assertSee('Convocation AG 2025.pdf');
    }

    public function test_creating_a_folder_that_already_exists_as_a_legacy_unslashed_folder_redirects_instead_of_duplicating(): void
    {
        $bureau = $this->createBureauUser();

        LibraryFile::create([
            'filename' => 'ag.pdf', 'original_name' => 'Convocation AG 2025.pdf', 'path' => 'library/ag.pdf',
            'mime_type' => 'application/pdf', 'size' => 100, 'folder' => 'Bureau/AG 2025', 'visibility' => 'members',
            'uploaded_by' => $bureau->id,
        ]);

        $this->actingAs($bureau)->post(route('documents.create-folder'), ['name' => 'AG 2025', 'parent' => '/Bureau'])
            ->assertRedirect(route('documents.index', ['folder' => '/Bureau/AG 2025']));

        $this->assertDatabaseMissing('library_files', ['original_name' => '.folder', 'folder' => '/Bureau/AG 2025']);
    }
}
