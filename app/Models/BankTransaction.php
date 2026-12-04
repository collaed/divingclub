<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $transaction_ref
 * @property Carbon|null $transaction_date
 * @property string|null $amount
 * @property string|null $communication
 * @property string|null $counterparty
 * @property int|null $matched_payment_id
 * @property string|null $match_score
 * @property string|null $match_reason
 * @property string|null $status
 * @property string|null $statement_ref
 * @property string|null $confirmed_by
 * @property string|null $pending_amount the share of this transaction not yet linked to a member account (e.g. a family member with no profile yet) — only set while status is 'partially_assigned'
 * @property string|null $pending_note who or what the pending share is for
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BankTransaction extends Model
{
    protected $fillable = ['transaction_date', 'amount', 'communication', 'counterparty', 'matched_payment_id', 'match_score', 'match_reason', 'status', 'statement_ref', 'confirmed_by', 'pending_amount', 'pending_note'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date'];
    }

    /** @return BelongsTo<PaymentExpected, $this> */
    public function matchedPayment(): BelongsTo
    {
        return $this->belongsTo(PaymentExpected::class, 'matched_payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * Every PaymentExpected created from this transaction when it covered
     * several people (manual split or family lump-payment backfill) —
     * matchedPayment() only ever points at the first one, for the single-
     * match case. Empty for an ordinary one-person match.
     *
     * @return HasMany<PaymentExpected, $this>
     */
    public function splitPayments(): HasMany
    {
        return $this->hasMany(PaymentExpected::class, 'bank_transaction_id');
    }
}
