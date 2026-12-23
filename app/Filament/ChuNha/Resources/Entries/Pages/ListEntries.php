<?php

namespace App\Filament\ChuNha\Resources\Entries\Pages;

use App\Filament\ChuNha\Resources\Entries\EntryResource;
use Filament\Resources\Pages\ListRecords;

class ListEntries extends ListRecords
{
    protected static string $resource = EntryResource::class;

    protected static ?string $title = 'Thu chi';
}
