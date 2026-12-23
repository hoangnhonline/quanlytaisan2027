<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Filament\Resources\Leases\LeaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLeases extends ListRecords
{
    protected static string $resource = LeaseResource::class;

    protected static ?string $title = 'Hợp đồng thuê';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
