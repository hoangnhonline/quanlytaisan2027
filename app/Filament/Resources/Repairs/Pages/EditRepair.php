<?php

namespace App\Filament\Resources\Repairs\Pages;

use App\Exceptions\BusinessException;
use App\Filament\Resources\Repairs\RepairResource;
use App\Models\RepairItem;
use App\Models\RepairOption;
use App\Repairs\RepairService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class EditRepair extends EditRecord
{
    protected static string $resource = RepairResource::class;

    protected static ?string $title = 'Chỉnh phương án sửa chữa';

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['options'] = $this->getRecord()->currentOptions()->with('items')->get()->map(fn (RepairOption $option): array => [
            ...$option->only(['name', 'days', 'expected_rent']),
            'items' => $option->items->map(fn (RepairItem $item): array => $item->only(['name', 'amount']))->all(),
        ])->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(RepairService::class)->update($record, Arr::except($data, 'options'), $data['options']);
        } catch (BusinessException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
            $this->halt(true);
        }
    }

    protected function getRedirectUrl(): string
    {
        return RepairResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
