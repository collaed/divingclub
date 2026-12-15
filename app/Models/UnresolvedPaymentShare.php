<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named share of a split bank transaction for someone with no member
 * profile yet (e.g. a child brought to the pool whose parent hasn't
 * registered them). Tracked here so it can be credited in one click once
 * that person gets a profile, instead of being lost in an old statement.
 *
 * @property int $id
 * @property int $bank_transaction_id
 * @property string $name
 * @property string $amount
 * @property int|null $matched_user_id
 * @property Carbon|null $matched_at
 * @property int|null $matched_by
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UnresolvedPaymentShare extends Model
{
    protected $fillable = ['bank_transaction_id', 'name', 'amount', 'matched_user_id', 'matched_at', 'matched_by', 'created_by'];

    protected function casts(): array
    {
        return ['matched_at' => 'datetime'];
    }

    /** @return BelongsTo<BankTransaction, $this> */
    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }
}
