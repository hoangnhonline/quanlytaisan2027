<?php

namespace App\Filament\ChuNha\Resources\Statements\Pages;

use App\Filament\ChuNha\Resources\Statements\StatementResource;
use App\Models\OwnerStatement;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewStatement extends ViewRecord
{
    protected static string $resource = StatementResource::class;

    public function getTitle(): string
    {
        return 'Sao kê tháng '.$this->getRecord()->month();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('In, lưu PDF')->color('gray')
                ->url(fn (OwnerStatement $record): string => route('statements.print', $record), shouldOpenInNewTab: true),
        ];
    }
}
