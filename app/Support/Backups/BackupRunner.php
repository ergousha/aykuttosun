<?php

declare(strict_types=1);

namespace App\Support\Backups;

use App\Domain\Backups\BackupPolicy;
use App\Models\Media;
use App\Models\User;
use App\Support\Deployment\ReleaseState;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Günlük yedeğin adım adım ilerleyen motoru (TG-DB-11, TG-ARC-01/02; docs/kararlar.md K-D3-04).
 *
 * Paylaşımlı sunucuda tek cron, dakikada bir `schedule:run` çalıştırır ve süreç 256 MB bellekle, yaklaşık bir
 * dakikalık pencerede kalmalıdır. Yedek bu yüzden durumu dosyada tutulan aşamalara bölünür; her adım verilen son
 * ana (deadline) kadar ilerler, kalanı bir sonraki dakikaya bırakır:
 *
 *   1. database   tek tutarlı anlık görüntüyle veritabanı dökümü (gzip, akarak) → arşive ilk kayıt
 *   2. media-list medya dizininin dosya listesi (o anki hâli) dosyalar.json'a
 *   3. media      dosyalar sırayla arşive eklenir; her dosyadan sonra arşiv boyutu ve sıra kaydedilir. Süreç
 *                 yarıda ölürse sonraki adım arşivi son tam dosyanın sonuna keserek sürdürür
 *   4. finalize   manifest.json, arşiv sonu, <ad>.tar olarak yerine taşıma, bilgi dosyası, eski yedeklerin silinmesi
 *
 * Arşiv tek bir .tar dosyasıdır (TarWriter): veritabanı dökümü (veritabani.sql.gz), medya (medya/…) ve manifest.
 * Aynı anda tek adım çalışır (önbellek kilidi).
 */
final readonly class BackupRunner
{
    public const string LOCK = 'backups:step';

    public const string DUMP_FILE = 'veritabani.sql.gz';

    public const string MEDIA_PREFIX = 'medya/';

    public const string MANIFEST = 'manifest.json';

    public const int FORMAT = 1;

    public function __construct(
        private BackupStore $store,
        private DatabaseDumper $dumper,
        private CacheRepository $cache,
        private FilesystemFactory $disks,
        private Filesystem $files,
        private ReleaseState $release,
    ) {}

    /**
     * Süren yedek (en yeni çalışma dizinindeki etkin durum); yoksa null. Uzun süre ilerlemeyen yedek başarısız sayılır.
     */
    public function current(): ?BackupRun
    {
        $latest = null;

        foreach ($this->files->directories($this->store->workRoot()) as $directory) {
            $run = BackupRun::load($directory);

            if ($run instanceof BackupRun && (! $latest instanceof BackupRun || $run->startedAt->greaterThan($latest->startedAt))) {
                $latest = $run;
            }
        }

        if ($latest instanceof BackupRun && $latest->isActive() && ($latest->updatedAt ?? $latest->startedAt)->lessThan(CarbonImmutable::now()->subHours(BackupStore::STALE_HOURS))) {
            $this->fail($latest, 'Yedek uzun süre ilerlemedi; yarıda kaldı.');
        }

        return $latest;
    }

    public function active(): ?BackupRun
    {
        $run = $this->current();

        return $run instanceof BackupRun && $run->isActive() ? $run : null;
    }

    /**
     * Yeni bir yedek başlatır (henüz adım atmaz).
     *
     * @throws RuntimeException süren bir yedek varsa
     */
    public function start(string $trigger, ?User $user = null, ?CarbonInterface $now = null): BackupRun
    {
        if ($this->active() instanceof BackupRun) {
            throw new RuntimeException('Şu anda bir yedek alınıyor; bitince yeniden deneyin.');
        }

        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());
        $name = $this->uniqueName(BackupPolicy::name($now));
        $directory = $this->store->workRoot().'/'.$name;
        $this->files->ensureDirectoryExists($directory, 0750);

        $run = new BackupRun($name, $directory, $trigger, $now, $user?->id, $user?->name);
        $run->save();

        if ($trigger === BackupRun::TRIGGER_SCHEDULED) {
            $this->store->updateState(['last_scheduled_day' => BackupPolicy::localDay($now)]);
        }

        return $run;
    }

    /**
     * Süren yedeği $deadline'a (Unix zamanı, saniye) kadar ilerletir. Başka bir adım çalışıyorsa hiçbir şey yapmaz.
     */
    public function step(float $deadline): ?BackupRun
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return $this->advance($deadline);
        }

        $lock = $store->lock(self::LOCK, 600);

        if (! $lock->get()) {
            return $this->active();
        }

        try {
            return $this->advance($deadline);
        } finally {
            $lock->release();
        }
    }

    /**
     * Yedeği sonuna kadar alır (komut satırı ve testler; süre sınırı yok).
     */
    public function runToCompletion(string $trigger = BackupRun::TRIGGER_MANUAL, ?User $user = null): BackupRun
    {
        $run = $this->start($trigger, $user);

        do {
            $run = $this->step(INF) ?? $run;
        } while ($run->isActive());

        return $run;
    }

    private function advance(float $deadline): ?BackupRun
    {
        $run = $this->active();

        if (! $run instanceof BackupRun) {
            return null;
        }

        try {
            // Her adım en az bir iş yapar (ilerleme garantisi); sonrakiler son ana kadar.
            do {
                match ($run->phase) {
                    BackupRun::PHASE_DATABASE => $this->dumpDatabase($run),
                    BackupRun::PHASE_MEDIA_LIST => $this->listMedia($run),
                    BackupRun::PHASE_MEDIA => $this->archiveMedia($run, $deadline),
                    BackupRun::PHASE_FINALIZE => $this->finalize($run),
                    default => throw new RuntimeException('Bilinmeyen yedek aşaması: '.$run->phase),
                };
            } while ($run->isActive() && microtime(true) < $deadline);
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($run, $exception instanceof RuntimeException ? $exception->getMessage() : 'Yedek alınamadı.');
        }

        return $run;
    }

    private function dumpDatabase(BackupRun $run): void
    {
        $dump = $run->directory.'/'.self::DUMP_FILE;
        $run->tables = $this->dumper->dump($dump);
        $run->databaseBytes = (int) filesize($dump);

        $archive = TarWriter::resume($run->archivePath(), 0);

        try {
            $archive->addFile(self::DUMP_FILE, $dump);
            $run->tarSize = $archive->size();
        } finally {
            $archive->close();
        }

        $this->files->delete($dump);
        $run->phase = BackupRun::PHASE_MEDIA_LIST;
        $run->save();
    }

    private function listMedia(BackupRun $run): void
    {
        $disk = $this->disks->disk(Media::disk());
        $files = [];

        foreach ($disk->allFiles() as $path) {
            // .htaccess gibi gizli dosyalar çalışma zamanında yeniden üretilir (RuntimeDirectories).
            if (preg_match('#(^|/)\.#', $path) === 1) {
                continue;
            }

            $files[] = $path;
        }

        sort($files);

        file_put_contents($run->filesPath(), json_encode($files, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $run->mediaTotal = count($files);
        $run->mediaNext = 0;
        $run->phase = BackupRun::PHASE_MEDIA;
        $run->save();
    }

    private function archiveMedia(BackupRun $run, float $deadline): void
    {
        /** @var list<string> $files */
        $files = json_decode((string) file_get_contents($run->filesPath()), true, 4, JSON_THROW_ON_ERROR);
        $disk = $this->disks->disk(Media::disk());
        $archive = TarWriter::resume($run->archivePath(), $run->tarSize);

        try {
            $first = true;

            while ($run->mediaNext < count($files) && ($first || microtime(true) < $deadline)) {
                $first = false;
                $path = $files[$run->mediaNext];
                $source = $disk->path($path);

                if (is_file($source)) {
                    $archive->addFile(self::MEDIA_PREFIX.$path, $source);
                    $run->mediaBytes += (int) filesize($source);
                } else {
                    // Liste alındıktan sonra silinen dosya (kalıcı silinen medya).
                    $run->mediaSkipped++;
                }

                $run->mediaNext++;
                $run->tarSize = $archive->size();
                $run->save();
            }
        } finally {
            $archive->close();
        }

        if ($run->mediaNext >= count($files)) {
            $run->phase = BackupRun::PHASE_FINALIZE;
            $run->save();
        }
    }

    private function finalize(BackupRun $run): void
    {
        $finishedAt = CarbonImmutable::now();
        $info = [
            'format' => self::FORMAT,
            'name' => $run->name,
            'created_at' => $run->startedAt->toIso8601String(),
            'finished_at' => $finishedAt->toIso8601String(),
            'trigger' => $run->trigger,
            'created_by' => $run->userName,
            'release' => $this->release->currentRelease() ?? 'dev',
            'database' => [
                'file' => self::DUMP_FILE,
                'bytes' => $run->databaseBytes,
                'tables' => $run->tables,
            ],
            'media' => [
                'prefix' => self::MEDIA_PREFIX,
                'count' => $run->mediaNext - $run->mediaSkipped,
                'bytes' => $run->mediaBytes,
                'skipped' => $run->mediaSkipped,
            ],
        ];

        $archive = TarWriter::resume($run->archivePath(), $run->tarSize);
        $archive->addString(self::MANIFEST, json_encode($info, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $archive->finish();

        $target = $this->store->archivePath($run->name);

        if (! rename($run->archivePath(), $target)) {
            throw new RuntimeException('Yedek dosyası yerine taşınamadı.');
        }

        $this->store->writeInfo($run->name, $info);
        $run->tarSize = (int) filesize($target);
        $run->phase = BackupRun::PHASE_DONE;
        $run->save();

        $this->store->updateState(['last_result' => [
            'name' => $run->name,
            'status' => 'ok',
            'at' => $finishedAt->toIso8601String(),
        ]]);
        $this->files->deleteDirectory($run->directory);
        $this->store->prune($finishedAt);

        Log::info('Yedek alındı.', ['name' => $run->name, 'bytes' => $run->tarSize, 'media' => $run->mediaNext - $run->mediaSkipped]);
    }

    private function fail(BackupRun $run, string $message): void
    {
        $run->phase = BackupRun::PHASE_FAILED;
        $run->error = $message;
        $run->save();
        $this->files->delete($run->archivePath());
        $this->files->delete($run->directory.'/'.self::DUMP_FILE);

        $this->store->updateState(['last_result' => [
            'name' => $run->name,
            'status' => 'failed',
            'error' => $message,
            'at' => CarbonImmutable::now()->toIso8601String(),
        ]]);

        Log::error('Yedek alınamadı.', ['name' => $run->name, 'error' => $message]);
    }

    private function uniqueName(string $name): string
    {
        $candidate = $name;
        $suffix = 2;

        while (is_file($this->store->archivePath($candidate)) || is_dir($this->store->workRoot().'/'.$candidate)) {
            $candidate = $name.'-'.$suffix++;
        }

        return $candidate;
    }
}
