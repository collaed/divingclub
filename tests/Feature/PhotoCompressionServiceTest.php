<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\PhotoCompressionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoCompressionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_near_lossless_photo_is_recompressed_smaller(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('event-photos/1/original.jpg', $this->gradientJpeg(98));

        $result = app(PhotoCompressionService::class)->compress('event-photos/1/original.jpg', 'image/jpeg');

        $this->assertSame('event-photos/1/original.jpg', $result['path']);
        $this->assertSame('image/jpeg', $result['mime']);
        $this->assertLessThan(
            strlen($this->gradientJpeg(98)),
            Storage::disk('public')->size($result['path'])
        );
    }

    public function test_a_non_jpeg_source_is_converted_and_the_old_file_removed(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('event-photos/1/original.png', $this->gradientPng());

        $result = app(PhotoCompressionService::class)->compress('event-photos/1/original.png', 'image/png');

        $this->assertSame('event-photos/1/original.jpg', $result['path']);
        $this->assertSame('image/jpeg', $result['mime']);
        Storage::disk('public')->assertExists('event-photos/1/original.jpg');
        Storage::disk('public')->assertMissing('event-photos/1/original.png');
    }

    public function test_an_undecodable_file_is_left_untouched(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('event-photos/1/original.heic', 'not a real image');

        $result = app(PhotoCompressionService::class)->compress('event-photos/1/original.heic', 'image/heic');

        $this->assertSame('event-photos/1/original.heic', $result['path']);
        $this->assertSame('image/heic', $result['mime']);
        Storage::disk('public')->assertExists('event-photos/1/original.heic');
    }

    public function test_an_already_tiny_image_is_left_untouched_rather_than_inflated(): void
    {
        Storage::fake('public');
        $img = imagecreatetruecolor(4, 4);
        imagefill($img, 0, 0, imagecolorallocate($img, 10, 20, 30));
        ob_start();
        imagepng($img, null, 9);
        $tiny = ob_get_clean();
        imagedestroy($img);
        Storage::disk('public')->put('event-photos/1/tiny.png', $tiny);

        $result = app(PhotoCompressionService::class)->compress('event-photos/1/tiny.png', 'image/png');

        $this->assertSame('event-photos/1/tiny.png', $result['path']);
        $this->assertSame('image/png', $result['mime']);
    }

    /** A smooth gradient compresses realistically (unlike flat/random synthetic images). */
    private function gradientJpeg(int $quality): string
    {
        $w = 600;
        $h = 400;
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

    private function gradientPng(): string
    {
        $w = 600;
        $h = 400;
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
        imagepng($img, null, 0);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data;
    }
}
