<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's running credit/debit account — one row per adjustment, never a
 * single mutable balance field, so the current balance is always derived
 * (balanceFor()) rather than something that can quietly drift out of sync
 * with what actually happened (see the Keran/Luc reconciliation mismatch
 * this table exists to prevent a repeat of).
 *
 * @property int $id
 * @property int $user_id
 * @property string $amount positive = credit owed to the member, negative = they owe more
 * @property string $reason
 * @property int|null $payment_expected_id
 * @property int|null $created_by
 */
class MemberAccountEntry extends Model
{
    protected $fillable = ['user_id', 'amount', 'reason', 'payment_expected_id', 'created_by'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PaymentExpected, $this> */
    public function paymentExpected(): BelongsTo
    {
        return $this->belongsTo(PaymentExpected::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function balanceFor(int $userId): float
    {
        return (float) self::where('user_id', $userId)->sum('amount');
    }
}
