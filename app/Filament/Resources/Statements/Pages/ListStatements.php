<?php

namespace App\Filament\Resources\Statements\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Statements\StatementResource;
use App\Settlement\StatementService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListStatements extends ListRecords
{
    protected static string $resource = StatementResource::class;

    protected static ?string $title = 'Đối soát chủ nhà';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('build')->label('Lập sao kê tháng')
                ->authorize(fn (): bool => Gate::allows(Permission::RecordMoney))
                ->modalDescription('Gom thu chi của từng chủ nhà thành bản nháp. Lập lại thì bản nháp được tính lại, kỳ đã chốt giữ nguyên.')
                ->schema([
                    Select::make('month')->label('Tháng')->required()->selectablePlaceholder(false)
                        ->options(fn (): array => collect(range(0, 11))->mapWithKeys(function (int $i): array {
                            $month = CarbonImmutable::today()->startOfMonth()->subMonths($i);

                            return [$month->toDateString() => $month->format('m/Y').($i === 0 ? ' (chưa hết tháng)' : '')];
                        })->all())
                        ->default(fn (): string => CarbonImmutable::today()->startOfMonth()->subMonth()->toDateString())
                        ->helperText('Khoản phát sinh sau khi gửi duyệt tự sang kỳ sau.'),
                ])
                ->action(function (array $data): void {
                    $count = app(StatementService::class)->buildAll(CarbonImmutable::parse($data['month']));
                    $count
                        ? Notification::make()->success()->title("Đã lập {$count} sao kê")->send()
                        : Notification::make()->warning()->title('Không có sao kê nào cần lập')->body('Tháng này không có thu chi, đã chốt, hoặc kỳ trước còn chưa chốt.')->send();
                }),
        ];
    }
}
