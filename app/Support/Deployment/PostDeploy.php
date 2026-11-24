<?php

declare(strict_types=1);

namespace App\Support\Deployment;

use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Deploy sonrası adımlar (TG §10.3 adım 5, TG-ENV-10, TG-ARC-01).
 *
 * Hostinger yalnızca `git pull` yapar; sunucudaki tek cron her dakika `php artisan schedule:run` çalıştırır.
 * Zamanlayıcı bu sınıfı her dakika çağırır. RELEASE içeriği en son uygulanan sürümden farklıysa sırasıyla:
 *
 *   1. bakım modu açılır (errors::503 görünümü önceden çizilir, Retry-After 60 sn)
 *   2. app:prepare-directories  (app-data altındaki dizinler, public/media/.htaccess)
 *   3. migrate --force
 *   4. config:cache, route:cache, view:cache
 *   5. tam sayfa önbelleği geçersiz kılınır (PageCache sürümü artar)
 *   6. bakım modu kapatılır
 *
 * Hepsi aynı PHP sürecinde, Artisan çekirdeğiyle çalışır; harici komut çağrılmaz.
 *
 * Hata davranışı (docs/kararlar.md K-B4-04): hata hangi adımda olursa olsun site bakım modunda BIRAKILMAZ.
 * Önbellek adımında hata olduysa config/route önbelleği silinir (uygulama önbelleksiz çalışır). Hata
 * ayrıntısı günlüğe ve durum dosyasına yazılır; /health bekleyen migration'ı raporladığı için deploy iş akışı
 * kırmızı olur. Aynı sürüm 5 dakika arayla en çok 3 kez denenir; sonra yeni bir RELEASE veya
 * `php artisan app:post-deploy --force` gerekir. Deploy'dan önce bakım modu elle açılmışsa açık bırakılır.
 */
final readonly class PostDeploy
{
    public const int MAX_ATTEMPTS = 3;

    public const int RETRY_AFTER_SECONDS = 300;

    public const string LOCK = 'deploy:post-deploy';

    /** Kilidin süresi (saniye): yarıda kalan bir süreç kilidi sonsuza dek tutmasın. */
    public const int LOCK_SECONDS = 900;

    /** @var array<string, mixed> */
    public const array DOWN_OPTIONS = ['--render' => 'errors::503', '--retry' => 60];

    /**
     * Bakım modu açıkken çalışan komutlar (sırasıyla).
     *
     * @var list<array{step: string, command: string, parameters: array<string, mixed>}>
     */
    public const array COMMANDS = [
        ['step' => 'dizinler', 'command' => 'app:prepare-directories', 'parameters' => []],
        ['step' => 'migration', 'command' => 'migrate', 'parameters' => ['--force' => true]],
        ['step' => 'önbellek', 'command' => 'config:cache', 'parameters' => []],
        ['step' => 'önbellek', 'command' => 'route:cache', 'parameters' => []],
        ['step' => 'önbellek', 'command' => 'view:cache', 'parameters' => []],
    ];

    public function __construct(
        private ReleaseState $state,
        private ArtisanRunner $artisan,
        private PageCache $pageCache,
        private CacheFactory $cache,
        private LoggerInterface $logger,
        private Application $app,
    ) {}

    /**
     * @param  bool  $force  sürüm uygulanmış olsa veya deneme sınırı dolmuş olsa da adımları çalıştırır
     */
    public function run(bool $force = false): PostDeployResult
    {
        $release = $this->state->currentRelease();

        if ($release === null) {
            return PostDeployResult::skipped(null, 'RELEASE dosyası yok; deploy sonrası adım gerekmiyor.');
        }

        $state = $this->state->read();

        if (! $force && $state['applied'] === $release && $state['running'] === null) {
            return PostDeployResult::skipped($release, 'Bu sürüm zaten uygulanmış.');
        }

        if (! $force && $state['failed_release'] === $release) {
            if ($state['failures'] >= self::MAX_ATTEMPTS) {
                return PostDeployResult::skipped($release, sprintf(
                    'Sürüm %d kez başarısız oldu; yeni bir deploy veya "php artisan app:post-deploy --force" gerekir.',
                    $state['failures'],
                ));
            }

            $lastFailure = $state['last_failure_at'] !== null ? Carbon::parse($state['last_failure_at']) : null;

            if ($lastFailure instanceof Carbon && $lastFailure->addSeconds(self::RETRY_AFTER_SECONDS)->isFuture()) {
                return PostDeployResult::skipped($release, 'Önceki deneme başarısız oldu; yeniden denemeden önce bekleniyor.');
            }
        }

        $store = $this->cache->store()->getStore();

        if (! $store instanceof LockProvider) {
            // file, database ve array depoları kilit sağlar; zamanlayıcının withoutOverlapping'i de korur.
            return $this->apply($release, $state['running'] !== null);
        }

        $lock = $store->lock(self::LOCK, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return PostDeployResult::skipped($release, 'Deploy sonrası adımlar başka bir süreçte çalışıyor.');
        }

        try {
            return $this->apply($release, $state['running'] !== null);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  bool  $resuming  önceki deneme yarıda kaldı (bakım modu açıksa onu o deneme açtı)
     */
    private function apply(string $release, bool $resuming): PostDeployResult
    {
        // Bakım modu deploy'dan önce elle açılmışsa açık kalır; yarıda kalan denemenin açtığı kapatılır.
        $keepDown = $this->app->isDownForMaintenance() && ! $resuming;
        $startedAt = Carbon::now();

        $this->state->markRunning($release, $startedAt);
        $this->logger->info('Deploy sonrası adımlar başladı.', ['release' => $release, 'resuming' => $resuming]);

        $step = 'bakım modu';

        try {
            if (! $this->app->isDownForMaintenance()) {
                $this->call('down', self::DOWN_OPTIONS);
            }

            foreach (self::COMMANDS as $command) {
                $step = $command['step'];
                $this->call($command['command'], $command['parameters']);
            }

            $step = 'tam sayfa önbelleği';
            $this->pageCache->invalidate();
        } catch (Throwable $exception) {
            return $this->fail($release, $step, $exception, $keepDown);
        }

        $this->bringUp($keepDown);
        $this->state->markApplied($release, Carbon::now());

        $seconds = round($startedAt->diffInMilliseconds(Carbon::now()) / 1000, 1);
        $this->logger->info('Deploy sonrası adımlar tamamlandı.', ['release' => $release, 'seconds' => $seconds]);

        return PostDeployResult::applied($release, sprintf('Sürüm uygulandı (%s sn).', $seconds));
    }

    private function fail(string $release, string $step, Throwable $exception, bool $keepDown): PostDeployResult
    {
        $error = sprintf('%s adımı başarısız: %s', $step, $exception->getMessage());

        $this->logger->error('Deploy sonrası adımlar başarısız oldu; site bakım modundan çıkarılıyor.', [
            'release' => $release,
            'step' => $step,
            'exception' => $exception,
        ]);

        if ($step === 'önbellek') {
            // Yarım kalmış önbellek yerine önbelleksiz çalışmak güvenlidir.
            $this->callQuietly('config:clear');
            $this->callQuietly('route:clear');
        }

        // Yeni kod çalışmaya başladı; eski koddan üretilmiş sayfalar sunulmasın.
        try {
            $this->pageCache->invalidate();
        } catch (Throwable $pageCacheError) {
            $this->logger->warning('Tam sayfa önbelleği geçersiz kılınamadı.', ['exception' => $pageCacheError]);
        }

        $this->bringUp($keepDown);
        $this->state->markFailed($release, $error, Carbon::now());

        return PostDeployResult::failed($release, $error);
    }

    private function bringUp(bool $keepDown): void
    {
        if ($keepDown) {
            $this->logger->notice('Bakım modu deploy öncesinde açıktı; açık bırakıldı.');

            return;
        }

        if (! $this->app->isDownForMaintenance()) {
            return;
        }

        $result = $this->artisan->call('up');

        if (! $result->successful()) {
            $this->logger->critical('Bakım modu kapatılamadı; "php artisan up" elle çalıştırılmalı.', ['output' => $result->output]);
        }
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function call(string $command, array $parameters = []): void
    {
        $result = $this->artisan->call($command, $parameters);

        if (! $result->successful()) {
            throw new RuntimeException(sprintf('"%s" çıkış kodu %d: %s', $command, $result->exitCode, $result->output));
        }

        $this->logger->info(sprintf('Deploy sonrası: %s tamam.', $command));
    }

    private function callQuietly(string $command): void
    {
        try {
            $this->artisan->call($command);
        } catch (Throwable $exception) {
            $this->logger->warning(sprintf('Deploy sonrası: %s çalıştırılamadı.', $command), ['exception' => $exception]);
        }
    }
}
