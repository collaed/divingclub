<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $bank_transaction_id the transaction this row was created from via a manual/family split (several rows can share one)
 * @property int|null $user_id
 * @property string|null $type
 * @property int|null $event_id
 * @property string|null $season_year
 * @property string|null $amount_due
 * @property string|null $communication
 * @property array $components
 * @property string|null $status
 * @property bool $provisional
 * @property string|null $refund_review_needed
 * @property string|null $amount_paid
 * @property Carbon|null $paid_at
 * @property string|null $reconciled_by
 * @property Carbon|null $reconciled_at
 * @property string|null $bank_statement_ref
 * @property Carbon|null $bank_statement_date
 * @property string|null $payment_method
 * @property string|null $note
 * @property Carbon|null $insurance_registered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentExpected extends Model
{
    use HasFactory;

    protected $table = 'payment_expected';

    protected $fillable = ['bank_transaction_id', 'user_id', 'type', 'event_id', 'season_year', 'amount_due', 'communication', 'components', 'status', 'provisional', 'refund_review_needed', 'amount_paid', 'paid_at', 'reconciled_by', 'reconciled_at', 'bank_statement_ref', 'bank_statement_date', 'payment_method', 'note', 'insurance_registered_at'];

    protected function casts(): array
    {
        return ['components' => 'array', 'provisional' => 'boolean', 'paid_at' => 'date', 'reconciled_at' => 'datetime', 'insurance_registered_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<BankTransaction, $this> */
    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class);
    }
}
