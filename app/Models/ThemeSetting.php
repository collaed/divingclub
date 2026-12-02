<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $key
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ThemeSetting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value'];

    /**
     * Read unconditionally by several request-global concerns (SetLocale
     * middleware, the theme view composer, the license watermark) on every
     * request regardless of route — including, pre-install, the install
     * wizard's own page, before migrations have created this table.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            return static::where('key', $key)->value('value') ?? $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function all_settings(): array
    {
        return static::pluck('value', 'key')->toArray();
    }
}
