<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Content\ContentType;
use App\Support\Content\ContentModels;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * "Özet" kontrol ekranı (docs/uygulama-plani.md §6, TG-APP-05, İG §3). Bileşenler app/Filament/Widgets'tan keşfedilir:
 * AccountWidget, OverviewStats (B1), ContentOverview, OperationsOverview (Admin), UpcomingEvents, UpcomingScheduled,
 * TopContentLastWeek, TodayWisdom (D3). Sayılar 60 sn önbellekli. "Hızlı ekle" kullanıcının ekleyebildiği içerik
 * türlerinin oluşturma sayfalarına gider (İG §3 "hızlı içerik ekleme kısayolları").
 */
class Dashboard extends BaseDashboard
{
    /** Hızlı ekle menüsündeki türler. */
    public const array QUICK_CREATE = ['makale', 'deneme', 'siir', 'soz', 'ayet', 'hadis', 'etkinlik'];

    #[\Override]
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    #[\Override]
    protected static ?string $navigationLabel = 'Özet';

    /** Ana kapsayıcı data-test="panel-ozet" taşır (TG-TST-04, tests/senaryolar/README.md). */
    #[\Override]
    protected string $view = 'filament.pages.dashboard';

    public function getTitle(): string|Htmlable
    {
        return 'Özet';
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (self::QUICK_CREATE as $value) {
            $class = app(ContentModels::class)->classFor(ContentType::from($value));
            $resource = $class === null ? null : Filament::getModelResource($class);

            if ($resource === null || ! $resource::hasPage('create') || ! $resource::canCreate()) {
                continue;
            }

            $actions[] = Action::make('create-'.$value)
                ->label('Yeni '.mb_strtolower(ContentType::from($value)->label()))
                ->url($resource::getUrl('create'));
        }

        if ($actions === []) {
            return [];
        }

        return [
            ActionGroup::make($actions)
                ->label('Hızlı ekle')
                ->icon(Heroicon::OutlinedPlus)
                ->button()
                ->extraAttributes(['data-test' => 'ozet-hizli-ekle']),
        ];
    }
}
