<?php

namespace App\Filament\Resources\Owners\Pages;

use App\Filament\Resources\Owners\OwnerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOwners extends ListRecords
{
    protected static string $resource = OwnerResource::class;

    protected static ?string $title = 'Chủ nhà';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
