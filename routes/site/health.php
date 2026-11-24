<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// Sağlık denetimi (TG-ENV-06). Oturumsuz "site" grubunda; JSON ve no-store olduğu için tam sayfa önbelleğine girmez.
Route::middleware('site')->group(static function (): void {
    Route::get('/health', HealthController::class)->name('health');
});
