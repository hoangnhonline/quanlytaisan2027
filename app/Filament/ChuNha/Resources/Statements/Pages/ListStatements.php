<?php

namespace App\Filament\ChuNha\Resources\Statements\Pages;

use App\Filament\ChuNha\Resources\Statements\StatementResource;
use Filament\Resources\Pages\ListRecords;

class ListStatements extends ListRecords
{
    protected static string $resource = StatementResource::class;

    protected static ?string $title = 'Sao kê tháng';
}
