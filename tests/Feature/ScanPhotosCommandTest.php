<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\MemberDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScanPhotosCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_thumbnails_flag_backfills_missing_thumbnails(): void
    {
        $photo = $this->seedPhoto($this->gradientJpeg(50));

        $this->artisan('photos:scan', ['--thumbnails' => true])->assertExitCode(0);

        $photo->refresh();
        $this->assertNotNull($photo->thumbnail_path);
        Storage::disk('public')->assertExists($photo->thumbnail_path);
    }

    public function test_without_the_flag_thumbnails_are_left_untouched(): void
    {
        $photo = $this->seedPhoto($this->gradientJpeg(50));

        $this->artisan('photos:scan')->assertExitCode(0);

        $photo->refresh();
        $this->assertNull($photo->thumbnail_path);
    }

    public function test_compress_flag_recompresses_existing_originals(): void
    {
        $original = $this->gradientJpeg(98);
        $photo = $this->seedPhoto($original);
        $originalSize = strlen($original);

        $this->artisan('photos:scan', ['--compress' => true])->assertExitCode(0);

        $photo->refresh();
        $this->assertLessThan($originalSize, Storage::disk('public')->size($photo->path));
    }

    /** Older imports often left mime_type empty even though the file is a real image. */
    public function test_backfill_still_processes_photos_with_an_empty_mime_type(): void
    {
        $original = $this->gradientJpeg(98);
        $photo = $this->seedPhoto($original, mime: '');
        $originalSize = strlen($original);

        $this->artisan('photos:scan', ['--thumbnails' => true, '--compress' => true])->assertExitCode(0);

        $photo->refresh();
        $this->assertNotNull($photo->thumbnail_path);
        Storage::disk('public')->assertExists($photo->thumbnail_path);
        $this->assertLessThan($originalSize, Storage::disk('public')->size($photo->path));
    }

    /** Seed a fresh event + photo backed by a real stored image, returning the model. */
    private function seedPhoto(string $jpegBytes, string $mime = 'image/jpeg'): EventPhoto
    {
        Storage::fake('public');

        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        DB::table($roleTable)->insertOrIgnore(['id' => 2, 'name' => 'Member', 'slug' => 'member']);
        DB::table('member_statuses')->insertOrIgnore(['id' => 1, 'name' => 'Active', 'slug' => 'active']);

        $user = User::create([
            'username' => 'scanphototester'.uniqid(),
            'primary_email' => uniqid('scanphototester').'@example.test',
            'password' => 'Password1',
            'role_id' => 2,
            'status_id' => 1,
            'email_verified_at' => now(),
        ]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Scan', 'last_name' => 'Tester']);

        $event = Event::create([
            'title' => 'Backfill Dive',
            'event_date' => now()->addDays(7),
            'event_type' => 'quarry',
            'created_by' => $user->id,
        ]);

        $path = 'event-photos/'.$event->id.'/existing.jpg';
        Storage::disk('public')->put($path, $jpegBytes);

        return EventPhoto::create([
            'event_id' => $event->id,
            'uploaded_by' => $user->id,
            'path' => $path,
            'mime_type' => $mime,
            'quality_score' => 50,
            'has_faces' => false,
            'gdpr_consent' => true,
            'file_hash' => uniqid('backfill-test-hash'),
        ]);
    }

    /** A smooth gradient compresses realistically (unlike a flat/single-colour synthetic image). */
    private function gradientJpeg(int $quality): string
    {
        $w = 300;
        $h = 200;
        $img = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $r = (int) (($x / $w) * 255);
                $g = (int) (($y / $h) * 255);
                $b = (int) ((sin($x / 20) + 1) * 127);
                imagesetpixel($img, $x, $y, imagecolorallocate($img, $r, $g, $b));
            }
        }
        ob_start();
        imagejpeg($img, null, $quality);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }
}
