<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\ChuNhaPanelProvider;
use App\Providers\Filament\QuanTriPanelProvider;

return [
    AppServiceProvider::class,
    QuanTriPanelProvider::class,
    ChuNhaPanelProvider::class,
];
