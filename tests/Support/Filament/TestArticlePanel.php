<?php

declare(strict_types=1);

namespace Tests\Support\Filament;

use App\Domain\Content\ContentType;
use App\Support\Content\ContentModels;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;
use Tests\Support\Filament\TestArticles\TestArticleResource;
use Tests\Support\Models\TestArticle;

/**
 * YALNIZCA TEST: TestArticleResource'u "panel" paneline ve rotalarına ekler; "makale" türünü TestArticle'a
 * bağlar (ContentModels). Uygulama kodunda (app/) test kaynağı yoktur. Her testin başında çağrılır
 * (uygulama her testte yeniden kurulur).
 */
final class TestArticlePanel
{
    public static function register(): void
    {
        $panel = Filament::getPanel('panel');
        $panel->resources([TestArticleResource::class]);
        Filament::setCurrentPanel($panel);

        Route::name('filament.panel.')
            ->prefix($panel->getPath())
            ->middleware($panel->getMiddleware())
            ->group(static function () use ($panel): void {
                Route::middleware($panel->getAuthMiddleware())->group(static function () use ($panel): void {
                    TestArticleResource::registerRoutes($panel);
                });
            });

        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();

        app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
    }
}
