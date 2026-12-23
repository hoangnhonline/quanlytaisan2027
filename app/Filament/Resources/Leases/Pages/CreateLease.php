<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Billing\LeaseService;
use App\Exceptions\BusinessException;
use App\Filament\Resources\Leases\LeaseResource;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLease extends CreateRecord
{
    protected static string $resource = LeaseResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(LeaseService::class)->create($data);
        } catch (BusinessException $e) {
            Notification::make()->danger()->title($e->getMessage())->persistent()->send();
            $this->halt(true);
        }
    }
}
