<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * <x-library-file-select> renders a hidden id field + a type-to-search text
 * input backed by a <datalist>, same pattern as <x-member-select> — picked
 * for the tracked-document send form (admin/document-dispatch/create),
 * which used to dump every PDF in the library into one giant <select>.
 * The folder path rides along in the searchable label so typing part of a
 * folder name narrows it down too, without a separate folder browser.
 */
#[Group('p1')]
class LibraryFileSelectComponentTest extends TestCase
{
    public function test_the_folder_path_is_part_of_the_searchable_label(): void
    {
        $files = collect([
            (object) ['id' => 1, 'original_name' => 'AGM 2027.pdf', 'folder' => '/Bureau/AG 2027'],
            (object) ['id' => 2, 'original_name' => 'Rules.pdf', 'folder' => '/'],
        ]);

        View::share('errors', new ViewErrorBag);
        $html = Blade::render('<x-library-file-select name="library_file_id" :files="$files" />', ['files' => $files]);

        $this->assertStringContainsString('value="AGM 2027.pdf — /Bureau/AG 2027"', $html);
        // Root-folder files aren't cluttered with a meaningless "/" suffix.
        $this->assertStringContainsString('value="Rules.pdf"', $html);
        $this->assertStringNotContainsString('Rules.pdf — /', $html);
    }

    public function test_it_is_a_single_text_input_not_an_endless_select(): void
    {
        $files = collect(range(1, 50))->map(fn (int $i) => (object) ['id' => $i, 'original_name' => "File {$i}.pdf", 'folder' => '/']);

        View::share('errors', new ViewErrorBag);
        $html = Blade::render('<x-library-file-select name="library_file_id" :files="$files" />', ['files' => $files]);

        $this->assertStringNotContainsString('<select', $html);
        $this->assertStringContainsString('data-datalist-select-input="library_file_id"', $html);
    }
}
