<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Audit\AuditLogger;
use App\Domain\Content\ContentType;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Publishing\PublicationStateMachine;
use App\Domain\Security\HtmlSanitizer;
use App\Domain\Settings\Settings;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Filament\WhatsApp\WhatsAppEventPanel;
use App\Support\Csp\CspNonce;
use App\Support\PageCache\PageCache;
use App\Support\WorkQueue\WorkQueueMarkdown;
use DateTimeInterface;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(function (Application $app): ImageManager {
            $config = $app->make('config');

            $driver = $config->get('image.driver') === 'imagick' && extension_loaded('imagick')
                ? new ImagickDriver
                : new GdDriver;

            /** @var array<string, bool> $options */
            $options = $config->get('image.options', []);

            return new ImageManager($driver, ...$options);
        });

        $this->app->alias(ImageManager::class, ImageManagerInterface::class);

        $this->registerCoreContracts();
    }

    public function boot(): void
    {
        // Panelde tarih seçicileri, tablo kolonları ve infolist alanları İstanbul saatiyle gösterilir;
        // veritabanı ve uygulama UTC'dir (docs/uygulama-plani.md §4.1).
        FilamentTimezone::set(fn (): string => $this->displayTimezone());

        // İçerik modelleri çok biçimli ilişkilerde ContentType takma adıyla yazılır (K-C0-01). enforceMorphMap
        // kullanılmaz: User, Media, Menu … satırları tam sınıf adıyla kalır.
        /** @var array<string, class-string<Model>> $morphMap sınıflar modüllerde yazılır (Dalga C) */
        $morphMap = ContentType::morphMap();
        Relation::morphMap($morphMap);

        // WhatsApp parçaları etkinlik ve başvuru ekranlarına (D1'in genişletme noktaları; K-D2-09, K-DE-03). Yalnızca
        // kapanışlar kaydedilir; işlem ve kolon nesneleri ekran çizilirken üretilir.
        WhatsAppEventPanel::register($this->app->make(EventPanelExtensions::class));
    }

    /**
     * Çekirdek sözleşmeler (docs/uygulama-plani.md §3).
     */
    private function registerCoreContracts(): void
    {
        $this->app->singleton(PublicationStateMachine::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(PageCache::class);

        // İstek (veya kuyruk işi) başına: ayarların bellek içi kopyası ve CSP nonce'u her istekte yenilenir.
        $this->app->scoped(Settings::class);
        $this->app->scoped(CspNonce::class);

        $this->app->singleton(fn (Application $app): HtmlSanitizer => new HtmlSanitizer(
            $app->storagePath('framework/cache/htmlpurifier'),
        ));

        $this->app->singleton(fn (Application $app): WorkQueueMarkdown => new WorkQueueMarkdown(
            $app->storagePath('framework/cache/htmlpurifier'),
        ));

        $this->app->singleton(function (Application $app): PreviewUrl {
            $config = $app->make('config');
            $key = $config->get('app.key');

            if (! is_string($key) || $key === '') {
                throw new RuntimeException('Önizleme adresleri için APP_KEY tanımlı olmalıdır.');
            }

            if (str_starts_with($key, 'base64:')) {
                $key = (string) base64_decode(substr($key, 7), true);
            }

            $url = $config->get('app.url');

            return new PreviewUrl(
                $key,
                is_string($url) ? $url : '',
                clock: static fn (): DateTimeInterface => Carbon::now(),
            );
        });
    }

    private function displayTimezone(): string
    {
        $timezone = $this->app->make('config')->get('app.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Europe/Istanbul';
    }
}
