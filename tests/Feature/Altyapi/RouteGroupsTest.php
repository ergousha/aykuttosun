<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

test('her ziyaretçi rotası açıkça site veya web grubundadır', function (): void {
    $ungrouped = collect(Router::getRoutes()->getRoutes())
        ->reject(fn (Route $route): bool => str_starts_with($route->uri(), 'panel')
            || str_starts_with($route->uri(), 'livewire')
            || str_starts_with($route->uri(), 'filament'))
        ->reject(fn (Route $route): bool => array_intersect(['site', 'web'], $route->gatherMiddleware()) !== [])
        ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($ungrouped)->toBe([]);
})->group('TG-SEC-07');

test('ana sayfa site grubunda, oturumsuz sunulur', function (): void {
    $route = Router::getRoutes()->getByName('home');

    expect($route?->gatherMiddleware())->toContain('site')
        ->and($route?->gatherMiddleware())->not->toContain('web');

    $this->get('/')->assertOk()->assertHeader('X-Page-Cache', 'MISS');
});
