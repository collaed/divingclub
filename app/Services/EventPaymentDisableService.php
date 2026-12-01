<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Event;
use App\Models\PaymentExpected;
use Illuminate\Support\Facades\DB;

/**
 * Undoes an event's deposit/payment setup: clears the deposit schedule so no
 * further PaymentExpected rows are generated at registration time, and
 * removes the ones already generated for it — but only the ones nobody has
 * paid or reconciled against a bank transaction yet. A row with money
 * against it represents a real payment and is always left untouched.
 */
final class EventPaymentDisableService
{
    /** @return array{deleted: int, preserved: int} */
    public function disable(Event $event): array
    {
        return DB::transaction(function () use ($event) {
            $event->update([
                'deposit_1_date' => null,
                'deposit_1_amount' => null,
                'deposit_2_date' => null,
                'deposit_2_amount' => null,
                'deposit_3_date' => null,
                'deposit_3_amount' => null,
            ]);

            $payments = PaymentExpected::where('event_id', $event->id)->where('type', 'event')->get();

            $deletable = $payments->filter(
                fn (PaymentExpected $payment) => (float) ($payment->amount_paid ?? 0) === 0.0 && $payment->reconciled_at === null
            );

            PaymentExpected::whereIn('id', $deletable->pluck('id'))->delete();

            return [
                'deleted' => $deletable->count(),
                'preserved' => $payments->count() - $deletable->count(),
            ];
        });
    }
}
