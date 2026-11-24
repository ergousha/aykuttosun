<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\MediaServiceProvider;

return [
    AppServiceProvider::class,
    MediaServiceProvider::class,
    AdminPanelProvider::class,
];
