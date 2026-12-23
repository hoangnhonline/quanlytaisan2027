<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\On;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    public function getTitle(): string
    {
        return 'Hóa đơn '.$this->getRecord()->code();
    }

    protected function getHeaderActions(): array
    {
        return [InvoiceResource::readingsAction(), InvoiceResource::paymentAction()];
    }

    #[On('invoice-changed')]
    public function refreshInvoice(): void
    {
        $this->getRecord()->refresh();
    }
}
