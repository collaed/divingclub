<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LibraryFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class ArchiveOldLibraryYearsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function file(string $folder, string $visibility = 'members'): LibraryFile
    {
        return LibraryFile::create([
            'filename' => 'f.pdf',
            'original_name' => 'f.pdf',
            'path' => 'library/f.pdf',
            'mime_type' => 'application/pdf',
            'size' => 100,
            'folder' => $folder,
            'visibility' => $visibility,
            'uploaded_by' => $this->createMemberUser()->id,
        ]);
    }

    public function test_moves_a_plain_year_folder_older_than_the_threshold(): void
    {
        $old = $this->file('/Bureau/CR/2018');

        $this->artisan('library:archive-old-years --years=5')->assertSuccessful();

        $this->assertSame('/Bureau/CR/Archives/2018', $old->fresh()->folder);
    }

    public function test_leaves_a_recent_year_folder_untouched(): void
    {
        $recent = $this->file('/Bureau/CR/'.(now()->year - 1));

        $this->artisan('library:archive-old-years --years=5')->assertSuccessful();

        $this->assertSame('/Bureau/CR/'.(now()->year - 1), $recent->fresh()->folder);
    }

    public function test_archives_a_year_with_a_nested_subfolder_after_the_year(): void
    {
        $old = $this->file('/Bureau/AG/2018/docs', 'bureau');

        $this->artisan('library:archive-old-years --years=5')->assertSuccessful();

        $this->assertSame('/Bureau/AG/Archives/2018/docs', $old->fresh()->folder);
        $this->assertSame('bureau', $old->fresh()->visibility);
    }

    public function test_preserves_folders_without_a_leading_slash(): void
    {
        $old = $this->file('Compta/2017/4. Factures Payées', 'bureau');

        $this->artisan('library:archive-old-years --years=5')->assertSuccessful();

        $this->assertSame('Compta/Archives/2017/4. Factures Payées', $old->fresh()->folder);
    }

    public function test_is_idempotent_on_an_already_archived_folder(): void
    {
        $archived = $this->file('/Bureau/CR/Archives/2018');

        $this->artisan('library:archive-old-years --years=5')->assertSuccessful();

        $this->assertSame('/Bureau/CR/Archives/2018', $archived->fresh()->folder);
    }

    public function test_dry_run_previews_without_saving(): void
    {
        $old = $this->file('/Bureau/CR/2018');

        $this->artisan('library:archive-old-years --years=5 --dry-run')->assertSuccessful();

        $this->assertSame('/Bureau/CR/2018', $old->fresh()->folder);
    }

    public function test_years_option_controls_the_cutoff(): void
    {
        $twoYearsOld = $this->file('/Bureau/CR/'.(now()->year - 2));

        $this->artisan('library:archive-old-years --years=1')->assertSuccessful();

        $this->assertSame('/Bureau/CR/Archives/'.(now()->year - 2), $twoYearsOld->fresh()->folder);
    }
}
