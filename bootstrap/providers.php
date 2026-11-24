<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\MediaServiceProvider;
use App\Providers\SecurityServiceProvider;

return [
    AppServiceProvider::class,
    SecurityServiceProvider::class,
    MediaServiceProvider::class,
    AdminPanelProvider::class,
];
