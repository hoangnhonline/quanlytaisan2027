<?php

namespace App\Filament\Support;

use App\Enums\MoneyOrderStatus;
use App\Models\LedgerEntry;
use App\Models\OwnerStatement;
use App\Settlement\StatementService;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;

/** Nội dung sao kê, dùng chung cho trang quản trị và cổng chủ nhà để hai bên thấy cùng số liệu. */
class StatementView
{
    public static function components(OwnerStatement $statement, bool $forOwner): array
    {
        $statement->loadMissing(['owner', 'payout']);
        $report = app(StatementService::class)->report($statement);
        $text = fn (string $name, string $label, ?string $value): TextEntry => TextEntry::make($name)->label($label)->state($value)->placeholder('—');

        return [
            Section::make()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema(array_values(array_filter([
                $forOwner ? null : $text('who', 'Chủ nhà', $statement->owner->name),
                $forOwner ? null : TextEntry::make('status')->label('Trạng thái')->badge(),
                $text('closing', 'Tiền thuê còn lại cuối kỳ', StatementService::money($statement->closing_balance)),
                $text('payout_line', 'Chuyển cho chủ nhà', self::payout($statement)),
            ]))),
            ...array_map(fn (array $section): Section => Section::make($section['title'])->schema([
                View::make('filament.money-rows')->viewData(['rows' => $section['rows']]),
            ]), $report['sections']),
            Section::make('Chi tiết từng khoản')->collapsible()->schema([
                View::make('filament.money-rows')->viewData(['rows' => $report['entries']->map(fn (LedgerEntry $entry): array => [
                    self::line($entry), StatementService::money($entry->signed(), sign: true), false,
                ])->all() ?: [['Không có phát sinh trong kỳ', '', false]]]),
            ]),
        ];
    }

    public static function line(LedgerEntry $entry): string
    {
        return implode(' · ', array_filter([
            $entry->transaction->occurred_at->format('d/m/Y'),
            $entry->ownerLabel().($entry->isReversal() ? ' (ghi đảo)' : ''),
            $entry->property?->name,
        ]));
    }

    public static function payout(OwnerStatement $statement): ?string
    {
        $order = $statement->payout;

        return match (true) {
            $order === null => null,
            $order->amount === 0 => 'Không chuyển, để lại kỳ sau',
            $order->status === MoneyOrderStatus::DaXong => Money::format($order->amount).', ngày '.$order->paid_at->format('d/m/Y').", mã {$order->bank_ref}",
            $order->status === MoneyOrderStatus::DaDuyet => Money::format($order->amount).', chờ chuyển khoản',
            default => Money::format($order->amount).', chờ duyệt',
        };
    }
}
