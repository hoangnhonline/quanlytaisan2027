<?php

namespace App\Console\Commands;

use App\Enums\LedgerAccount;
use App\Ledger\Ledger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckLedger extends Command
{
    protected $signature = 'app:kiem-tra-so-cai';

    protected $description = 'Kiểm tra nợ có, số dư âm và in số dư từng tài khoản';

    public function handle(Ledger $ledger): int
    {
        $broken = DB::table('ledger_transactions as t')
            ->leftJoin('ledger_entries as e', 'e.transaction_id', '=', 't.id')
            ->groupBy('t.id')
            ->havingRaw('COALESCE(SUM(e.debit), 0) <> COALESCE(SUM(e.credit), 0) OR COUNT(e.id) = 0')
            ->pluck('t.id');

        $this->table(['Tài khoản', 'Số dư (đ)'], array_map(
            fn (LedgerAccount $account) => [$account->getLabel(), number_format($ledger->balance($account), 0, ',', '.')],
            LedgerAccount::cases(),
        ));

        if ($broken->isNotEmpty()) {
            $this->error('Giao dịch không cân: '.$broken->join(', '));

            return self::FAILURE;
        }

        // Tiền giữ hộ không bao giờ được âm. Tiền ứng và tiền cọc xét riêng từng việc, từng hợp đồng.
        $negative = 0;

        foreach (array_filter(LedgerAccount::cases(), fn (LedgerAccount $account) => $account->isHeldForOthers()) as $account) {
            $columns = match ($account) {
                LedgerAccount::OwnerAdvance, LedgerAccount::Deposit => ['e.owner_id', 'e.property_id', 't.source_type', 't.source_id'],
                LedgerAccount::Utility => ['e.owner_id', 'e.property_id'],
                default => ['e.owner_id'],
            };
            $rows = DB::table('ledger_entries as e')->join('ledger_transactions as t', 't.id', '=', 'e.transaction_id')
                ->where('e.account', $account->value)->groupBy($columns)
                ->havingRaw('SUM(e.credit) < SUM(e.debit)')
                ->selectRaw(implode(', ', $columns).', SUM(e.debit) - SUM(e.credit) AS missing')->get();

            foreach ($rows as $row) {
                $negative++;
                $this->error("{$account->getLabel()} bị âm ".number_format((int) $row->missing, 0, ',', '.')." đ, chủ nhà số {$row->owner_id}"
                    .(isset($row->source_id) ? ", chứng từ {$row->source_type} số {$row->source_id}" : '').'.');
            }
        }

        // Số dư cuối kỳ của mỗi sao kê phải bằng tổng mọi bút toán tiền thuê đã vào sao kê đến kỳ đó.
        $statements = DB::table('owner_statements as s')
            ->whereRaw('s.closing_balance <> (SELECT COALESCE(SUM(e.credit), 0) - COALESCE(SUM(e.debit), 0) FROM owner_statement_entries x
                JOIN owner_statements p ON p.id = x.statement_id JOIN ledger_entries e ON e.id = x.ledger_entry_id
                WHERE p.owner_id = s.owner_id AND p.period <= s.period AND e.account = ?)', [LedgerAccount::OwnerRent->value])
            ->pluck('s.id');

        if ($statements->isNotEmpty()) {
            $this->error('Sao kê không khớp sổ cái: '.$statements->join(', '));
        }

        if ($negative || $statements->isNotEmpty()) {
            return self::FAILURE;
        }

        $this->info('Sổ cái cân.');

        return self::SUCCESS;
    }
}
