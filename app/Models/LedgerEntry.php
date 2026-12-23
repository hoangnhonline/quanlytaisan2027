<?php

namespace App\Models;

use App\Enums\LedgerAccount;
use App\Enums\LedgerKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LedgerEntry extends Model
{
    /** Các tài khoản sổ là tiền của chủ nhà, chủ nhà xem được. */
    public const OWNER_ACCOUNTS = [LedgerAccount::OwnerRent, LedgerAccount::OwnerReserve, LedgerAccount::OwnerAdvance];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'account' => LedgerAccount::class,
            'debit' => 'integer',
            'credit' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa bút toán đã ghi sổ.'));
        static::deleting(fn () => throw new LogicException('Không xóa bút toán đã ghi sổ.'));
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'transaction_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** Dương là tiền vào tài khoản sổ này, âm là tiền ra. */
    public function signed(): int
    {
        return $this->account->increasesOnDebit() ? $this->debit - $this->credit : $this->credit - $this->debit;
    }

    /** Tên khoản theo cách chủ nhà hiểu. Bút toán đảo lấy tên của khoản bị đảo, nên hai số tự trừ nhau. */
    public function ownerLabel(): string
    {
        $transaction = $this->transaction;
        $reversal = $transaction->kind === LedgerKind::Reversal;
        $kind = $reversal ? $transaction->reversedTransaction->kind : $transaction->kind;

        if (in_array($kind, [LedgerKind::RentReceived, LedgerKind::DepositToDebt], true)) {
            return ($this->signed() > 0) !== $reversal ? 'Tiền thuê khách trả' : 'Hoa hồng công ty';
        }

        return $kind->getLabel();
    }

    public function isReversal(): bool
    {
        return $this->transaction->kind === LedgerKind::Reversal;
    }
}
