<?php

namespace App\Ledger;

use App\Enums\LedgerAccount;
use App\Enums\LedgerKind;
use App\Exceptions\LedgerException;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\Owner;
use App\Models\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cổng duy nhất để ghi sổ.
 *
 * Mỗi giao dịch: tổng nợ bằng tổng có, chỉ thuộc một chủ nhà, không chi quá số tiền đang giữ hộ,
 * và một khóa chống trùng chỉ ghi được một lần.
 */
class Ledger
{
    /**
     * @param  non-empty-list<Line>  $lines  dòng đầu là số tiền chính của giao dịch, dùng để hiển thị
     */
    public function post(
        LedgerKind $kind,
        Owner $owner,
        array $lines,
        string $key,
        ?Property $property = null,
        ?Model $source = null,
        ?CarbonInterface $occurredAt = null,
        ?string $bankRef = null,
        ?string $note = null,
        ?LedgerTransaction $reversalOf = null,
    ): LedgerTransaction {
        $debit = array_sum(array_map(fn (Line $line) => $line->debit, $lines));
        $credit = array_sum(array_map(fn (Line $line) => $line->credit, $lines));

        if ($debit === 0 || $debit !== $credit) {
            throw new LedgerException('Tổng nợ và tổng có không bằng nhau.');
        }

        if ($property && $property->owner_id !== $owner->id) {
            throw new LedgerException('Tài sản không thuộc chủ nhà này.');
        }

        if ($source && ! $source->exists) {
            throw new LedgerException('Chứng từ gốc chưa được lưu.');
        }

        $occurredAt ??= now();

        if ($occurredAt->isAfter(now()->endOfDay())) {
            throw new LedgerException('Ngày giao dịch không được ở tương lai.');
        }

        return DB::transaction(function () use ($kind, $owner, $lines, $key, $property, $source, $occurredAt, $bankRef, $note, $reversalOf) {
            // Các giao dịch của cùng một chủ nhà xếp hàng ở đây, nên số dư kiểm tra bên dưới luôn đúng.
            Owner::whereKey($owner->id)->lockForUpdate()->firstOrFail();

            $existing = LedgerTransaction::where('idempotency_key', $key)->lockForUpdate()->first();

            if ($existing) {
                return $this->sameAs($existing, $kind, $owner, $lines, $property, $source)
                    ? $existing
                    : throw new LedgerException('Mã giao dịch này đã dùng cho một giao dịch khác.');
            }

            $transaction = LedgerTransaction::create([
                'kind' => $kind,
                'idempotency_key' => $key,
                'amount' => max($lines[0]->debit, $lines[0]->credit),
                'owner_id' => $owner->id,
                'property_id' => $property?->id,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'reversal_of' => $reversalOf?->id,
                'bank_ref' => $bankRef,
                'note' => $note,
                'occurred_at' => $occurredAt,
                'created_by' => auth()->id() ?? throw new LedgerException('Cần đăng nhập để ghi sổ.'),
            ]);

            foreach ($lines as $line) {
                LedgerEntry::create([
                    'transaction_id' => $transaction->id,
                    'account' => $line->account,
                    'owner_id' => $owner->id,
                    'property_id' => $property?->id,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ]);
            }

            $this->ensureNotOverdrawn($owner, $lines, $property, $source);

            return $transaction;
        }, attempts: 3);
    }

    /** Ghi bút toán ngược. Giao dịch gốc giữ nguyên để truy lại. */
    public function reverse(LedgerTransaction $transaction, string $reason): LedgerTransaction
    {
        if (trim($reason) === '') {
            throw new LedgerException('Cần ghi lý do đảo giao dịch.');
        }

        if ($transaction->kind === LedgerKind::Reversal) {
            throw new LedgerException('Không đảo một bút toán đảo. Hãy ghi lại giao dịch đúng.');
        }

        $transaction->loadMissing(['entries', 'owner', 'property', 'source']);

        return $this->post(
            LedgerKind::Reversal,
            $transaction->owner,
            $transaction->entries->map(fn (LedgerEntry $entry) => ($entry->debit > 0
                ? Line::debit($entry->account, $entry->debit)
                : Line::credit($entry->account, $entry->credit))->reversed())->all(),
            "reversal:{$transaction->id}",
            $transaction->property,
            $transaction->source,
            note: $reason,
            reversalOf: $transaction,
        );
    }

    /** Số dư hiện tại. Bỏ trống điều kiện nào thì tính gộp theo điều kiện đó. */
    public function balance(
        LedgerAccount $account,
        ?Owner $owner = null,
        ?Property $property = null,
        ?Model $source = null,
        bool $lock = false,
    ): int {
        // Nối bảng thay vì truy vấn con: FOR UPDATE không khóa bảng nằm trong truy vấn con.
        $row = LedgerEntry::query()
            ->where('account', $account)
            ->when($owner, fn ($query) => $query->where('ledger_entries.owner_id', $owner->id))
            ->when($property, fn ($query) => $query->where('ledger_entries.property_id', $property->id))
            ->when($source, fn ($query) => $query
                ->join('ledger_transactions', 'ledger_transactions.id', '=', 'ledger_entries.transaction_id')
                ->where('ledger_transactions.source_type', $source->getMorphClass())
                ->where('ledger_transactions.source_id', $source->getKey()))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->toBase()
            ->selectRaw('COALESCE(SUM(debit), 0) AS debit, COALESCE(SUM(credit), 0) AS credit')
            ->first();

        return $account->increasesOnDebit()
            ? (int) $row->debit - (int) $row->credit
            : (int) $row->credit - (int) $row->debit;
    }

    /** @param list<Line> $lines */
    private function ensureNotOverdrawn(Owner $owner, array $lines, ?Property $property, ?Model $source): void
    {
        $accounts = collect($lines)->map->account->unique()->filter->isHeldForOthers();

        foreach ($accounts as $account) {
            $balance = match ($account) {
                // Tiền ứng của việc này không được dùng cho việc khác; tiền cọc gắn với từng hợp đồng.
                LedgerAccount::OwnerAdvance, LedgerAccount::Deposit => $this->balance($account, $owner, $property, $source, lock: true),
                LedgerAccount::Utility => $this->balance($account, $owner, $property, lock: true),
                default => $this->balance($account, $owner, lock: true),
            };

            if ($balance < 0) {
                throw new LedgerException(sprintf(
                    'Không đủ số dư "%s": thiếu %s đ.',
                    $account->getLabel(),
                    number_format(-$balance, 0, ',', '.'),
                ));
            }
        }
    }

    /** @param list<Line> $lines */
    private function sameAs(LedgerTransaction $existing, LedgerKind $kind, Owner $owner, array $lines, ?Property $property, ?Model $source): bool
    {
        // Đọc có khóa: nếu không, giao dịch ngoài đã mở từ trước sẽ không thấy bút toán vừa ghi.
        $format = fn (LedgerAccount $account, int $debit, int $credit): string => "{$account->value}:{$debit}:{$credit}";

        return $existing->kind === $kind
            && $existing->owner_id === $owner->id
            && $existing->property_id === $property?->id
            && $existing->source_type === $source?->getMorphClass()
            && $existing->source_id === $source?->getKey()
            && $existing->entries()->orderBy('id')->lockForUpdate()->get()->map(fn (LedgerEntry $e) => $format($e->account, $e->debit, $e->credit))->all()
                === array_map(fn (Line $l) => $format($l->account, $l->debit, $l->credit), $lines);
    }
}
