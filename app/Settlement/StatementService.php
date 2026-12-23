<?php

namespace App\Settlement;

use App\Enums\LedgerAccount;
use App\Enums\StatementStatus as Status;
use App\Exceptions\BusinessException;
use App\Models\LedgerEntry;
use App\Models\Owner;
use App\Models\OwnerStatement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sao kê tháng của chủ nhà.
 *
 * Sao kê gom các bút toán chưa nằm trong kỳ nào, có ngày đến hết tháng đó. Khoản ghi trễ sau khi chốt
 * tự sang kỳ sau với đúng ngày của nó, nên kỳ đã chốt không đổi mà không khoản nào bị sót.
 */
class StatementService
{
    public function build(Owner $owner, CarbonImmutable $month): OwnerStatement
    {
        $period = $month->startOfMonth();

        if ($period->gt(today())) {
            throw new BusinessException('Chưa đến tháng này.');
        }

        return DB::transaction(function () use ($owner, $period): OwnerStatement {
            // Cùng khóa với lúc ghi sổ, để không có bút toán chen vào giữa chừng.
            Owner::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $latest = OwnerStatement::where('owner_id', $owner->id)->orderByDesc('period')->lockForUpdate()->first();

            if ($latest && $latest->period->gt($period)) {
                throw new BusinessException("Đã có sao kê kỳ {$latest->month()} nên không lập kỳ trước đó được. Khoản ghi trễ tự vào kỳ sau.");
            }

            if ($latest && $latest->status !== Status::Nhap && $latest->period->eq($period)) {
                throw new BusinessException("Sao kê kỳ {$latest->month()} đã gửi duyệt hoặc đã chốt.");
            }

            if ($latest && $latest->status !== Status::DaChot && $latest->period->lt($period)) {
                throw new BusinessException("Hãy chốt kỳ {$latest->month()} trước.");
            }

            $statement = $latest?->period->eq($period) ? $latest : OwnerStatement::create([
                'owner_id' => $owner->id, 'period' => $period, 'created_by' => auth()->id(),
            ]);

            return $this->collect($statement);
        });
    }

    /** Lập hoặc tính lại bản nháp cho mọi chủ nhà có số liệu. Chủ nhà chưa làm được thì bỏ qua. */
    public function buildAll(CarbonImmutable $month): int
    {
        $built = 0;

        foreach (Owner::orderBy('id')->get() as $owner) {
            if (! $this->hasSomethingToReport($owner, $month)) {
                continue;
            }

            try {
                $this->build($owner, $month);
                $built++;
            } catch (BusinessException) {
                // Kỳ này đã chốt, hoặc kỳ trước còn chờ duyệt.
            }
        }

        return $built;
    }

    /**
     * Số liệu để hiển thị, dùng chung cho trang quản trị, cổng chủ nhà và bản in.
     *
     * @return array{sections: list<array{title: string, rows: list<array{string, string, bool}>}>, entries: Collection<int, LedgerEntry>}
     */
    public function report(OwnerStatement $statement): array
    {
        $entries = $statement->entries()->with(['property', 'transaction.reversedTransaction'])->get()
            ->sortBy([fn (LedgerEntry $a, LedgerEntry $b) => [$a->transaction->occurred_at, $a->id] <=> [$b->transaction->occurred_at, $b->id]])->values();
        $sections = [];

        foreach (LedgerEntry::OWNER_ACCOUNTS as $account) {
            $mine = $entries->where('account', $account);
            $opening = $account === LedgerAccount::OwnerRent ? $statement->opening_balance : $this->openingBalance($statement, $account);

            if ($account !== LedgerAccount::OwnerRent && $mine->isEmpty() && $opening === 0) {
                continue;
            }

            $rows = [['Số dư đầu kỳ', self::money($opening), false]];

            foreach ($mine->groupBy(fn (LedgerEntry $entry) => $entry->ownerLabel()) as $label => $group) {
                $rows[] = [$label, self::money($group->sum(fn (LedgerEntry $entry) => $entry->signed()), sign: true), false];
            }

            $rows[] = ['Số dư cuối kỳ', self::money($opening + $mine->sum(fn (LedgerEntry $entry) => $entry->signed())), true];
            $sections[] = ['title' => $account->getLabel(), 'rows' => $rows];
        }

        return ['sections' => $sections, 'entries' => $entries];
    }

    public static function money(int $amount, bool $sign = false): string
    {
        return ($amount < 0 ? '−' : ($sign && $amount > 0 ? '+' : '')).number_format(abs($amount), 0, ',', '.').' đ';
    }

    private function collect(OwnerStatement $statement): OwnerStatement
    {
        DB::table('owner_statement_entries')->where('statement_id', $statement->id)->delete();

        DB::table('owner_statement_entries')->insertUsing(['ledger_entry_id', 'statement_id'], $this->unreported($statement->owner_id, $statement->period)
            ->selectRaw('ledger_entries.id, ?', [$statement->id]));

        $opening = $this->openingBalance($statement, LedgerAccount::OwnerRent);
        $statement->update([
            'opening_balance' => $opening,
            'closing_balance' => $opening + self::sum(DB::table('owner_statement_entries as s')->where('s.statement_id', $statement->id), LedgerAccount::OwnerRent),
        ]);

        return $statement;
    }

    private function unreported(int $ownerId, CarbonImmutable $period): \Illuminate\Database\Query\Builder
    {
        return DB::table('ledger_entries')->join('ledger_transactions as t', 't.id', '=', 'ledger_entries.transaction_id')
            ->where('ledger_entries.owner_id', $ownerId)
            ->whereIn('ledger_entries.account', array_column(LedgerEntry::OWNER_ACCOUNTS, 'value'))
            ->where('t.occurred_at', '<', $period->addMonth())
            ->whereNotExists(fn ($query) => $query->from('owner_statement_entries')->whereColumn('ledger_entry_id', 'ledger_entries.id'));
    }

    private function openingBalance(OwnerStatement $statement, LedgerAccount $account): int
    {
        return self::sum(DB::table('owner_statement_entries as s')
            ->join('owner_statements as o', 'o.id', '=', 's.statement_id')
            ->where('o.owner_id', $statement->owner_id)->where('o.period', '<', $statement->period->toDateString()), $account);
    }

    private static function sum(\Illuminate\Database\Query\Builder $query, LedgerAccount $account): int
    {
        return (int) $query->join('ledger_entries as e', 'e.id', '=', 's.ledger_entry_id')
            ->where('e.account', $account->value)->selectRaw('COALESCE(SUM(e.credit), 0) - COALESCE(SUM(e.debit), 0) AS total')->value('total');
    }

    private function hasSomethingToReport(Owner $owner, CarbonImmutable $month): bool
    {
        $latest = OwnerStatement::where('owner_id', $owner->id)->orderByDesc('period')->first();

        return $latest?->closing_balance > 0 || $latest?->status === Status::Nhap || $this->unreported($owner->id, $month->startOfMonth())->exists();
    }
}
