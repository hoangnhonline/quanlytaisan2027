<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Filament\Resources\Properties\PropertyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProperty extends CreateRecord
{
    protected static string $resource = PropertyResource::class;

    protected int $rooms = 1;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->rooms = (int) ($data['rooms'] ?? 1);
        unset($data['rooms']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $this->getRecord()->createUnits($this->rooms);
    }
}
