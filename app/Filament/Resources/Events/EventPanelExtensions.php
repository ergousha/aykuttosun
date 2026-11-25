<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Container\Attributes\Singleton;

/**
 * Etkinlik ekranlarının başka paketlerce genişletilmesi (docs/kararlar.md K-D1-10). WhatsApp gönderimi (Dalga D2)
 * bu ekranlara kendi işlemlerini, kolonlarını ve ilişki yöneticisini D1'in dosyalarına dokunmadan, servis
 * sağlayıcısının boot() metodunda kaydeder:
 *
 *   $extensions = app(EventPanelExtensions::class);
 *   $extensions->relationManager(MessageDeliveriesRelationManager::class);              // etkinlik düzenleme sayfası
 *   $extensions->eventHeaderActions('whatsapp', fn (): array => [SendZoomLinkAction::make()]);
 *   $extensions->registrationRecordActions('whatsapp', fn (): array => [ResendAction::make()]);
 *   $extensions->registrationBulkActions('whatsapp', fn (): array => [SendToSelectedAction::make()]);
 *   $extensions->registrationColumns('whatsapp', fn (): array => [DeliveryStatusColumn::make()]);
 *   $extensions->registrationFilters('whatsapp', fn (): array => [DeliveryStatusFilter::make()]);
 *
 * Başvuru tablosu (RegistrationTable) hem etkinliğin "Başvurular" ilişki yöneticisinde hem de genel Başvurular
 * listesinde aynı genişletmeleri gösterir. Kayıtlar anahtarlıdır: aynı anahtar ikinci kez kaydedilirse öncekinin
 * yerine geçer. Kapsayıcıda tekildir (her uygulama örneğinde bir kez).
 */
#[Singleton]
final class EventPanelExtensions
{
    /** @var array<class-string, class-string> */
    private array $relationManagers = [];

    /** @var array<string, array<string, Closure(): array<mixed>>> */
    private array $factories = [];

    /**
     * @param  class-string  $class
     */
    public function relationManager(string $class): void
    {
        $this->relationManagers[$class] = $class;
    }

    /**
     * @return list<class-string>
     */
    public function relationManagers(): array
    {
        return array_values($this->relationManagers);
    }

    /**
     * @param  Closure(): list<Action>  $factory
     */
    public function eventHeaderActions(string $key, Closure $factory): void
    {
        $this->factories['event-header'][$key] = $factory;
    }

    /**
     * @param  Closure(): list<Action>  $factory
     */
    public function registrationRecordActions(string $key, Closure $factory): void
    {
        $this->factories['registration-record'][$key] = $factory;
    }

    /**
     * @param  Closure(): list<BulkAction>  $factory
     */
    public function registrationBulkActions(string $key, Closure $factory): void
    {
        $this->factories['registration-bulk'][$key] = $factory;
    }

    /**
     * @param  Closure(): list<Column>  $factory
     */
    public function registrationColumns(string $key, Closure $factory): void
    {
        $this->factories['registration-column'][$key] = $factory;
    }

    /**
     * @param  Closure(): list<BaseFilter>  $factory
     */
    public function registrationFilters(string $key, Closure $factory): void
    {
        $this->factories['registration-filter'][$key] = $factory;
    }

    /**
     * @return list<Action>
     */
    public function eventHeaderActionsFor(): array
    {
        /** @var list<Action> */
        return $this->build('event-header');
    }

    /**
     * @return list<Action>
     */
    public function registrationRecordActionsFor(): array
    {
        /** @var list<Action> */
        return $this->build('registration-record');
    }

    /**
     * @return list<BulkAction>
     */
    public function registrationBulkActionsFor(): array
    {
        /** @var list<BulkAction> */
        return $this->build('registration-bulk');
    }

    /**
     * @return list<Column>
     */
    public function registrationColumnsFor(): array
    {
        /** @var list<Column> */
        return $this->build('registration-column');
    }

    /**
     * @return list<BaseFilter>
     */
    public function registrationFiltersFor(): array
    {
        /** @var list<BaseFilter> */
        return $this->build('registration-filter');
    }

    /**
     * @return list<mixed>
     */
    private function build(string $slot): array
    {
        $items = [];

        foreach ($this->factories[$slot] ?? [] as $factory) {
            array_push($items, ...array_values($factory()));
        }

        return $items;
    }
}
