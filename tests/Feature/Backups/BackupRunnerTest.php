<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Models\Article;
use App\Models\Media;
use App\Support\Backups\BackupRun;
use App\Support\Backups\BackupRunner;
use App\Support\Backups\BackupScheduler;
use App\Support\Backups\BackupStore;
use App\Support\Backups\TarReader;
use App\Support\Backups\TarWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Backups\BackupTesting;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Media\CreatesMedia;

/*
| Günlük yedek (TG-DB-11, TG-ARC-01; docs/kararlar.md K-D3-04): saf PHP veritabanı dökümü + medya arşivi tek .tar
| dosyasında, dakikalık adımlara bölünmüş ve yarıda kalınca sürdürülebilir; yedek boş bir veritabanına geri yüklenir.
*/

uses(BackupTesting::class);

beforeEach(function (): void {
    Storage::fake('media');
    $this->useCommittedDataForBackups();
});

/**
 * @return array{article: Article, media: list<Media>}
 */
function backupFixture(int $files = 3): array
{
    $article = ContentFixtures::make(ContentType::Makale, 'Yedekte Kalan Yazı', 'Şükür ve sabır üzerine.');
    $media = [];

    foreach (range(1, $files) as $index) {
        $item = CreatesMedia::make(MediaType::Pdf);
        Storage::disk('media')->put($item->path, str_repeat('pdf-'.$index.'-', 300 * $index));
        $media[] = $item;
    }

    /** @var Article $article */
    $article->syncMedia(MediaRole::Pdf, $media[0]);
    Storage::disk('media')->put('.htaccess', 'php_flag engine off');

    return ['article' => $article, 'media' => $media];
}

test('yedek tek dosyada veritabanı dökümü, medya dosyaları ve manifesti içerir', function (): void {
    ['media' => $media] = backupFixture();

    $run = app(BackupRunner::class)->runToCompletion();
    $backup = app(BackupStore::class)->named($run->name);

    expect($run->phase)->toBe(BackupRun::PHASE_DONE)
        ->and($backup)->not->toBeNull()
        ->and($backup->path)->toStartWith($this->backupDirectory.'/aykuttosun-yedek-')
        ->and($backup->tables['articles'])->toBe(1)
        ->and($backup->tables['media'])->toBe(3)
        ->and($backup->mediaCount)->toBe(3);

    $entries = TarReader::listing($backup->path);

    expect(array_keys($entries))->toBe([
        'veritabani.sql.gz',
        ...collect($media)->map(fn (Media $item): string => 'medya/'.$item->path)->sort()->values()->all(),
        'manifest.json',
    ]);

    // Standart tar: PHP'nin kendi okuyucusu da açar.
    $phar = new PharData($backup->path);
    expect(iterator_count(new RecursiveIteratorIterator($phar)))->toBe(5);

    $manifest = json_decode((string) TarReader::read($backup->path, 'manifest.json'), true);
    expect($manifest['format'])->toBe(1)
        ->and($manifest['media']['count'])->toBe(3)
        // Oturum ve önbellek tablolarının yalnızca yapısı dökülür.
        ->and($manifest['database']['tables'])->not->toHaveKey('sessions')
        ->and($manifest['database']['tables'])->toHaveKey('users');
})->group('TG-DB-11', 'TG-ARC-01');

test('yedek boş bir veritabanına ve dizine geri yüklenir, manifestle doğrulanır', function (): void {
    ['article' => $article, 'media' => $media] = backupFixture();
    $run = app(BackupRunner::class)->runToCompletion();
    $path = app(BackupStore::class)->archivePath($run->name);
    $mediaTarget = $this->backupDirectory.'/geri-medya';

    $exit = Artisan::call('yedek:geri-yukle', [
        'dosya' => $path,
        '--veritabani' => $this->restoreDatabaseName(),
        '--medya' => $mediaTarget,
    ]);

    $output = Artisan::output();

    expect($exit)->toBe(0, $output)
        ->and($output)->toContain('Geri yükleme tamamlandı ve manifestle doğrulandı.');

    $restored = DB::connection()->table($this->restoreDatabaseName().'.articles')->first();

    expect($restored->title)->toBe('Yedekte Kalan Yazı')
        ->and($restored->slug)->toBe($article->slug)
        ->and(DB::table($this->restoreDatabaseName().'.media')->count())->toBe(3)
        ->and(DB::table($this->restoreDatabaseName().'.migrations')->count())->toBe(DB::table('migrations')->count());

    foreach ($media as $item) {
        expect(File::get($mediaTarget.'/'.$item->path))->toBe(Storage::disk('media')->get($item->path));
    }

    expect(File::exists($mediaTarget.'/.htaccess'))->toBeFalse();

    // Hedef artık dolu: --bosalt olmadan ikinci yükleme reddedilir, --bosalt ile yeniden kurulur.
    expect(Artisan::call('yedek:geri-yukle', ['dosya' => $path, '--veritabani' => $this->restoreDatabaseName()]))->toBe(1)
        ->and(Artisan::output())->toContain('Hedef veritabanı boş değil')
        ->and(Artisan::call('yedek:geri-yukle', ['dosya' => $path, '--veritabani' => $this->restoreDatabaseName(), '--bosalt' => true]))->toBe(0);
})->group('TG-DB-11');

test('yedek adım adım ilerler ve yarıda kalan yazma son tam dosyadan sürdürülür', function (): void {
    backupFixture(4);
    $runner = app(BackupRunner::class);
    $runner->start(BackupRun::TRIGGER_MANUAL);
    $steps = 0;

    do {
        // Her adım çok kısa: aşama başına en çok bir iş.
        $run = $runner->step(microtime(true) + 0.000_001);
        $steps++;

        if ($run !== null && $run->phase === BackupRun::PHASE_MEDIA && $run->mediaNext === 2) {
            // Süreç bir dosyanın ortasında öldü: arşivin sonunda yarım kayıt kaldı.
            file_put_contents($run->archivePath(), str_repeat('x', 777), FILE_APPEND);
        }
    } while ($run !== null && $run->isActive() && $steps < 50);

    $backup = app(BackupStore::class)->named($run->name);

    expect($run->phase)->toBe(BackupRun::PHASE_DONE)
        ->and($steps)->toBeGreaterThan(4)
        ->and($backup->mediaCount)->toBe(4)
        ->and(count(TarReader::listing($backup->path)))->toBe(6)
        ->and(iterator_count(new RecursiveIteratorIterator(new PharData($backup->path))))->toBe(6);
})->group('TG-DB-11');

test('süren bir yedek varken ikincisi başlatılamaz; uzun süre ilerlemeyen yedek başarısız sayılır', function (): void {
    $runner = app(BackupRunner::class);
    $runner->start(BackupRun::TRIGGER_MANUAL);

    expect(fn () => $runner->start(BackupRun::TRIGGER_MANUAL))->toThrow(RuntimeException::class, 'Şu anda bir yedek alınıyor');

    $this->travel(BackupStoreStaleHours() + 1)->hours();

    expect($runner->active())->toBeNull()
        ->and($runner->current()?->phase)->toBe(BackupRun::PHASE_FAILED)
        ->and(app(BackupStore::class)->state()['last_result']['status'])->toBe('failed');
})->group('TG-DB-11');

function BackupStoreStaleHours(): int
{
    return BackupStore::STALE_HOURS;
}

test('zamanlayıcı İstanbul 03:00ten sonra günde bir yedek alır', function (): void {
    backupFixture(1);
    $scheduler = app(BackupScheduler::class);

    Carbon::setTestNow(CarbonImmutable::parse('2026-11-25 02:30:00', 'Europe/Istanbul'));
    expect($scheduler->tick(processStartedAt: microtime(true)))->toBeNull();

    Carbon::setTestNow(CarbonImmutable::parse('2026-11-25 03:01:00', 'Europe/Istanbul'));
    $run = $scheduler->tick(processStartedAt: microtime(true));

    expect($run?->phase)->toBe(BackupRun::PHASE_DONE)
        ->and($run->trigger)->toBe(BackupRun::TRIGGER_SCHEDULED)
        ->and($run->name)->toBe('aykuttosun-yedek-2026-11-25-030100');

    // Aynı gün ikinci kez başlamaz; süre kalmadıysa (süreç 45 sn'yi doldurduysa) adım atılmaz.
    Carbon::setTestNow(CarbonImmutable::parse('2026-11-25 05:00:00', 'Europe/Istanbul'));
    expect($scheduler->tick(processStartedAt: microtime(true)))->toBeNull()
        ->and($scheduler->tick(processStartedAt: microtime(true) - 44))->toBeNull()
        ->and(app(BackupStore::class)->all())->toHaveCount(1);

    Carbon::setTestNow();
})->group('TG-DB-11', 'TG-ARC-02');

test('son 14 günün yedekleri tutulur, eskiler silinir', function (): void {
    $store = app(BackupStore::class);

    foreach ([20, 15, 3] as $daysAgo) {
        $created = CarbonImmutable::now()->subDays($daysAgo);
        $name = 'aykuttosun-yedek-'.$created->setTimezone('Europe/Istanbul')->format('Y-m-d-His');
        File::put($store->archivePath($name), 'tar');
        $store->writeInfo($name, ['created_at' => $created->toIso8601String()]);
    }

    expect($store->prune())->toHaveCount(2)
        ->and($store->all())->toHaveCount(1);
})->group('TG-DB-11');

test('geri yükleme bozuk veya eksik dosyayı ve hedef dışına çıkan yolu reddeder', function (): void {
    $broken = $this->backupDirectory.'/bozuk.tar';
    File::put($broken, str_repeat("\1", 1024));

    expect(Artisan::call('yedek:geri-yukle', ['dosya' => $broken, '--veritabani' => $this->restoreDatabaseName()]))->toBe(1)
        ->and(Artisan::call('yedek:geri-yukle', ['dosya' => $this->backupDirectory.'/yok.tar', '--veritabani' => $this->restoreDatabaseName()]))->toBe(1)
        ->and(Artisan::call('yedek:geri-yukle', ['dosya' => $broken, '--veritabani' => 'kötü; ad']))->toBe(2);

    $evil = $this->backupDirectory.'/kotu.tar';
    $writer = TarWriter::resume($evil, 0);
    $writer->addString('manifest.json', json_encode(['format' => 1, 'database' => ['tables' => []], 'media' => ['count' => 1]]));
    $writer->addString('medya/../../kacak.txt', 'x');
    $writer->finish();

    expect(Artisan::call('yedek:geri-yukle', ['dosya' => $evil, '--veritabani' => $this->restoreDatabaseName(), '--medya' => $this->backupDirectory.'/m']))->toBe(1)
        ->and(Artisan::output())->toContain('geçersiz medya yolu')
        ->and(File::exists($this->backupDirectory.'/kacak.txt'))->toBeFalse();
})->group('TG-DB-11');

test('yedek:al komutu yedeği sonuna kadar alır', function (): void {
    backupFixture(1);

    expect(Artisan::call('yedek:al'))->toBe(0)
        ->and(Artisan::output())->toContain('Yedek alındı:')
        ->and(app(BackupStore::class)->all())->toHaveCount(1);
})->group('TG-DB-11');
