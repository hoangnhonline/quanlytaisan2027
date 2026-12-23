<?php

namespace App\Filament\ChuNha\Resources\Properties\Pages;

use App\Filament\ChuNha\Resources\Properties\PropertyResource;
use Filament\Resources\Pages\ListRecords;

class ListProperties extends ListRecords
{
    protected static string $resource = PropertyResource::class;

    protected static ?string $title = 'Tài sản của tôi';
}
