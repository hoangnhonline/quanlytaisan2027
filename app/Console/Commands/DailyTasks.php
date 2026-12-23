<?php

namespace App\Console\Commands;

use App\Billing\InvoiceService;
use App\Billing\LeaseService;
use App\Settlement\StatementService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class DailyTasks extends Command
{
    protected $signature = 'app:hang-ngay';

    protected $description = 'Lập hóa đơn đến kỳ, đóng hợp đồng hết hạn, cập nhật phòng trống, lập nháp sao kê tháng trước';

    public function handle(InvoiceService $invoices, LeaseService $leases, StatementService $statements): int
    {
        $this->info('Hóa đơn mới: '.$invoices->generateDue());
        $this->info('Hợp đồng vừa hết hạn: '.$leases->closeExpired());
        $this->info('Sao kê nháp tháng trước: '.$statements->buildAll(CarbonImmutable::today()->startOfMonth()->subMonth()));

        return self::SUCCESS;
    }
}
