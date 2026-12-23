<?php

namespace App\Filament\ChuNha\Resources\Leases\Pages;

use App\Filament\ChuNha\Resources\Leases\LeaseResource;
use Filament\Resources\Pages\ViewRecord;

class ViewLease extends ViewRecord
{
    protected static string $resource = LeaseResource::class;

    public function getTitle(): string
    {
        return 'Hợp đồng '.$this->getRecord()->code();
    }
}
