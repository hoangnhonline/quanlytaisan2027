<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Billing\InvoiceService;
use App\Enums\Permission;
use App\Filament\Resources\Invoices\InvoiceResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected static ?string $title = 'Hóa đơn';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')->label('Lập hóa đơn đến kỳ')
                ->authorize(fn (): bool => Gate::allows(Permission::ManageLeases))
                ->action(function (): void {
                    $count = app(InvoiceService::class)->generateDue();
                    Notification::make()->success()->title($count ? "Đã lập {$count} hóa đơn" : 'Không có kỳ nào cần lập')->send();
                }),
        ];
    }
}
