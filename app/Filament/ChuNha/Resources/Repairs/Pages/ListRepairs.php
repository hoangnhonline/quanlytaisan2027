<?php

namespace App\Filament\ChuNha\Resources\Repairs\Pages;

use App\Filament\ChuNha\Resources\Repairs\RepairResource;
use Filament\Resources\Pages\ListRecords;

class ListRepairs extends ListRecords
{
    protected static string $resource = RepairResource::class;

    protected static ?string $title = 'Sửa chữa';
}
