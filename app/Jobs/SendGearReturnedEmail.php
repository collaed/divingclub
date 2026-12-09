<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendGearReturnedEmail implements ShouldQueue
{
    use Dispatchable, Queueable;

    /**
     * Returning several items in quick succession (one at a time, or a
     * handful of bureau members at the same equipment desk) shouldn't
     * produce one email per item — give it a minute to collect everything
     * for that member before sending.
     */
    private const DEBOUNCE_SECONDS = 60;

    public function __construct(public int $userId) {}

    /**
     * Accumulates items into a short-lived per-user cache bucket and
     * schedules exactly one delayed send: a return that finds a bucket
     * already pending just adds to it, rather than scheduling its own email.
     *
     * @param  list<array{short_number: string|null, name: string}>  $items
     */
    public static function enqueue(int $userId, array $items, ?int $weightQuantity = null): void
    {
        if ($items === [] && $weightQuantity === null) {
            return;
        }

        $key = self::cacheKey($userId);
        $pending = Cache::get($key);
        $isFirst = $pending === null;

        $pending ??= ['items' => [], 'weightQuantity' => null];
        $pending['items'] = [...$pending['items'], ...$items];
        if ($weightQuantity !== null) {
            $pending['weightQuantity'] = ($pending['weightQuantity'] ?? 0) + $weightQuantity;
        }

        Cache::put($key, $pending, self::DEBOUNCE_SECONDS + 60);

        if ($isFirst) {
            self::dispatch($userId)->delay(now()->addSeconds(self::DEBOUNCE_SECONDS));
        }
    }

    private static function cacheKey(int $userId): string
    {
        return "gear-returned-pending:{$userId}";
    }

    public function handle(): void
    {
        $pending = Cache::pull(self::cacheKey($this->userId));
        if ($pending === null) {
            return;
        }

        $user = User::find($this->userId);
        $email = $user?->primary_email;
        $items = $pending['items'];
        $weightQuantity = $pending['weightQuantity'];
        if (! $user || ! $email || ($items === [] && $weightQuantity === null)) {
            return;
        }

        try {
            $html = view('emails.gear-returned', [
                'items' => $items,
                'weightQuantity' => $weightQuantity,
            ])->render();

            Mail::html($html, fn ($m) => $m->to($email)->subject('Matériel restitué / Equipment returned'));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
