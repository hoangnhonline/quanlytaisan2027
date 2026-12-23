<?php

namespace App\Filament\ChuNha\Resources\Properties\Pages;

use App\Filament\ChuNha\Resources\Properties\PropertyResource;
use Filament\Resources\Pages\ViewRecord;

class ViewProperty extends ViewRecord
{
    protected static string $resource = PropertyResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }
}
