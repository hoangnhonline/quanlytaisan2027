<?php

namespace App\Filament\ChuNha\Resources\Leases\Pages;

use App\Filament\ChuNha\Resources\Leases\LeaseResource;
use Filament\Resources\Pages\ListRecords;

class ListLeases extends ListRecords
{
    protected static string $resource = LeaseResource::class;

    protected static ?string $title = 'Hợp đồng thuê';
}
