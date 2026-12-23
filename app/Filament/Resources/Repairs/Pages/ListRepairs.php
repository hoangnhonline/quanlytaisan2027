<?php

namespace App\Filament\Resources\Repairs\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Repairs\RepairResource;
use App\Filament\Support\BusinessAction;
use App\Repairs\RepairService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListRepairs extends ListRecords
{
    protected static string $resource = RepairResource::class;

    protected static ?string $title = 'Sửa chữa';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('emergency')->label('Việc khẩn cấp')->color('danger')
                ->authorize(fn (): bool => Gate::allows(Permission::ProposeRepairs))
                ->modalDescription('Chỉ dùng khi không kịp chờ chủ nhà duyệt, ví dụ vỡ ống nước ban đêm. Tiền chi từ quỹ dự phòng trong hạn mức; chủ nhà được báo ngay.')
                ->schema(RepairResource::jobFields())
                ->action(function (array $data, Action $action): void {
                    BusinessAction::run($action, function () use ($data): void {
                        $job = app(RepairService::class)->createEmergency($data);
                        $this->redirect(RepairResource::getUrl('view', ['record' => $job]));
                    }, 'Đã ghi việc khẩn cấp và báo chủ nhà');
                }),
            CreateAction::make()->label('Lập phương án'),
        ];
    }
}
