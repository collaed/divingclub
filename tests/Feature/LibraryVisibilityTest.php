<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LibraryFile;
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
        $response->assertSee('Contains '.LibraryFile::visibilityMeta()['bureau']['label'].' files', false);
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
        $response->assertSee('Contains '.LibraryFile::visibilityMeta()['bureau']['label'].' files', false);
    }
}
