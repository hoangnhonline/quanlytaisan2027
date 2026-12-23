<?php

namespace App\Filament\Support;

use App\Enums\RepairStatus;
use App\Models\Document;
use App\Models\RepairApproval;
use App\Models\RepairExpense;
use App\Models\RepairItem;
use App\Models\RepairJob;
use App\Models\RepairOption;
use App\Repairs\RepairService;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\Gate;

/** Nội dung một việc sửa chữa, dùng chung cho trang quản trị và cổng chủ nhà để hai bên thấy cùng số liệu. */
class RepairView
{
    public static function components(RepairJob $job, bool $forOwner): array
    {
        $service = app(RepairService::class);
        $job->loadMissing(['property.owner', 'unit', 'approvals.user', 'approvals.option', 'expenses.documents', 'documents']);
        $options = $job->currentOptions()->with('items')->get();
        // Bản đang soạn là việc nội bộ, chủ nhà chưa thấy.
        $showOptions = ! $forOwner || $job->status !== RepairStatus::Nhap;
        $text = fn (string $name, string $label, ?string $value): TextEntry => TextEntry::make($name)->label($label)->state($value)->placeholder('—');

        return array_values(array_filter([
            Section::make()->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema(array_filter([
                TextEntry::make('status')->label('Trạng thái')->badge(),
                $text('place', 'Tài sản', $job->property->name.($job->unit ? ' / '.$job->unit->name : '').', '.$job->property->address),
                $forOwner ? null : $text('owner', 'Chủ nhà', $job->property->owner->name),
                $text('why', 'Lý do', $job->reason)->columnSpanFull(),
            ])),
            $job->is_emergency || $job->approved_amount > 0 ? self::money($job, $service) : null,
            $job->status === RepairStatus::ChoDuyetThem ? Section::make('Công ty xin chi thêm')->columns(['default' => 1, 'sm' => 2])->schema([
                $text('x1', 'Mức mới, gồm phí', Money::format($job->withFee($job->extra_amount))),
                $text('x2', 'Cần ứng thêm', Money::format($job->withFee($job->extra_amount) - $job->withFee($job->approved_amount))),
                $text('x3', 'Lý do', $job->extra_reason)->columnSpanFull(),
            ]) : null,
            ...($showOptions ? $options->map(fn (RepairOption $option): Section => self::option($job, $option, $service))->all() : []),
            self::expenses($job),
            self::documents($job),
            $job->approvals->isEmpty() ? null : Section::make('Quyết định của chủ nhà')->schema([
                TextEntry::make('decisions')->hiddenLabel()->listWithLineBreaks()->state($job->approvals->sortBy('id')->map(fn (RepairApproval $a): string => implode(' · ', array_filter([
                    $a->created_at->format('d/m/Y H:i'), $a->user->name, $a->decision->getLabel(), $a->option?->label(),
                    $a->amount !== null ? Money::format($a->amount) : null, $a->note,
                ])))->values()->all()),
            ]),
        ]));
    }

    private static function money(RepairJob $job, RepairService $service): Section
    {
        $done = $job->status === RepairStatus::HoanThanh;
        $spent = $service->spent($job);
        $rows = $job->is_emergency
            ? ['Đã chi từ quỹ dự phòng' => $spent, $done ? 'Phí quản lý' : 'Còn được chi' => $done ? $job->fee : $service->remainingBudget($job)]
            : array_filter([
                'Mức chủ nhà đã duyệt, gồm phí' => $job->withFee($job->approved_amount),
                'Còn phải ứng' => $service->missingAdvance($job) ?: null,
                'Đã chi' => $spent,
                'Phí quản lý' => $done ? $job->fee : null,
                'Tiền ứng công ty đang giữ' => $service->held($job),
            ], fn (?int $value): bool => $value !== null);

        // Việc đã hủy hoặc xong thì không còn khoản phải ứng.
        if (in_array($job->status, [RepairStatus::HoanThanh, RepairStatus::Huy], true)) {
            unset($rows['Còn phải ứng']);
        }

        return Section::make($job->is_emergency ? 'Chi khẩn cấp' : 'Tiền')->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->schema(
            collect($rows)->map(fn (int $amount, string $label): TextEntry => TextEntry::make('m'.crc32($label))->label($label)->state(Money::format($amount)))->values()->all(),
        );
    }

    private static function option(RepairJob $job, RepairOption $option, RepairService $service): Section
    {
        $cost = $option->cost();
        $rows = $option->items->map(fn (RepairItem $item): array => [$item->name, Money::format($item->amount), false])->all();
        $rows[] = ['Tổng tiền làm', Money::format($cost), $job->repair_percent === null];

        if ($job->repair_percent !== null) {
            $rows[] = ['Phí quản lý '.str_replace('.', ',', (string) (float) $job->repair_percent).'%', Money::format($job->withFee($cost) - $cost), false];
            $rows[] = ['Chủ nhà cần ứng', Money::format($job->withFee($cost)), true];
        }

        $payback = $service->paybackMonths($job, $option);

        return Section::make($option->label())
            ->description($option->id === $job->approved_option_id ? 'Chủ nhà đã chọn phương án này' : null)
            ->columns(['default' => 2, 'lg' => 4])->schema([
                View::make('filament.money-rows')->viewData(['rows' => $rows])->columnSpanFull(),
                TextEntry::make("days{$option->id}")->label('Thời gian làm')->state($option->days.' ngày'),
                TextEntry::make("now{$option->id}")->label('Tiền thuê hiện tại')->state($job->current_rent > 0 ? Money::format($job->current_rent).'/tháng' : 'Đang trống'),
                TextEntry::make("rent{$option->id}")->label('Tiền thuê dự kiến sau sửa')->state($option->expected_rent ? Money::format($option->expected_rent).'/tháng' : null)->placeholder('Không đổi'),
                TextEntry::make("payback{$option->id}")->label('Hoàn vốn, ước tính')->placeholder('—')
                    ->state($payback === null ? null : 'Khoảng '.str_replace('.', ',', (string) $payback).' tháng'),
            ]);
    }

    private static function expenses(RepairJob $job): ?Section
    {
        $expenses = $job->expenses->whereNull('reversed_at')->sortBy('spent_at');

        return $expenses->isEmpty() ? null : Section::make('Đã chi')->schema($expenses->map(fn (RepairExpense $expense): TextEntry => TextEntry::make("e{$expense->id}")
            ->label($expense->spent_at->format('d/m/Y').' · '.$expense->vendor)
            ->state(Money::format($expense->amount))
            ->belowContent(self::links($expense->documents, 'Xem chứng từ')))->values()->all());
    }

    private static function documents(RepairJob $job): ?Section
    {
        return $job->documents->isEmpty() ? null : Section::make('Ảnh và giấy tờ')->schema(self::links($job->documents));
    }

    /** @return list<TextEntry> */
    private static function links(iterable $documents, ?string $label = null): array
    {
        return collect($documents)->filter(fn (Document $document): bool => Gate::allows('view', $document))
            ->map(fn (Document $document): TextEntry => TextEntry::make("d{$document->id}")->hiddenLabel()->state($label ?? $document->title)
                ->color('primary')->url($document->temporaryUrl(), shouldOpenInNewTab: true))->values()->all();
    }
}
