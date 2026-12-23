<?php

namespace App\Filament\Resources\Repairs\Pages;

use App\Exceptions\BusinessException;
use App\Filament\Resources\Repairs\RepairResource;
use App\Repairs\RepairService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateRepair extends CreateRecord
{
    protected static string $resource = RepairResource::class;

    protected static ?string $title = 'Lập phương án sửa chữa';

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(RepairService::class)->create(Arr::except($data, 'options'), $data['options']);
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
