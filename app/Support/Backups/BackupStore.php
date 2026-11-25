<?php

declare(strict_types=1);

namespace App\Support\Backups;

use App\Domain\Backups\BackupPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use JsonException;
use RuntimeException;

/**
 * Yedek dizini (TG-DB-11): storage_path('backups') — üretimde app-data/backups/ (public_html dışında, web'den
 * erişilemez). Tamamlanmış yedek <ad>.tar + <ad>.json (bilgi ve son indirme); süren yedekler .calisma/<ad>/;
 * genel durum (son indirme, son zamanlanmış gün, son sonuç) durum.json. Liste dosya sisteminden okunur; veritabanı
 * yedekten geri yüklendiğinde yedek listesi bozulmaz (docs/kararlar.md K-D3-04).
 */
final readonly class BackupStore
{
    public const string WORK_DIRECTORY = '.calisma';

    public const string STATE_FILE = 'durum.json';

    /** Bu kadar saat ilerlemeyen (güncellenmeyen) yedek yarıda kalmış sayılır. */
    public const int STALE_HOURS = 6;

    public function __construct(
        private Application $app,
        private Config $config,
        private Filesystem $files,
    ) {}

    public function root(): string
    {
        // config('backups.path') yalnızca testlerin geçici dizini içindir; uygulamada storage/backups (app-data/backups).
        $configured = $this->config->get('backups.path');
        $root = is_string($configured) && $configured !== '' ? rtrim($configured, '/') : $this->app->storagePath('backups');

        if (! $this->files->isDirectory($root)) {
            $this->files->makeDirectory($root, 0750, true);
        }

        return $root;
    }

    public function workRoot(): string
    {
        $work = $this->root().'/'.self::WORK_DIRECTORY;

        if (! $this->files->isDirectory($work)) {
            $this->files->makeDirectory($work, 0750, true);
        }

        return $work;
    }

    public function archivePath(string $name): string
    {
        return $this->root().'/'.$name.BackupPolicy::EXTENSION;
    }

    public function infoPath(string $name): string
    {
        return $this->root().'/'.$name.'.json';
    }

    /**
     * Tamamlanmış yedekler, en yeni önce.
     *
     * @return list<BackupInfo>
     */
    public function all(): array
    {
        $backups = [];

        foreach ($this->files->glob($this->root().'/'.BackupPolicy::NAME_PREFIX.'*.json') as $infoPath) {
            $info = $this->load(basename($infoPath, '.json'));

            if ($info instanceof BackupInfo) {
                $backups[] = $info;
            }
        }

        usort($backups, static fn (BackupInfo $a, BackupInfo $b): int => $b->createdAt <=> $a->createdAt ?: strcmp($b->name, $a->name));

        return $backups;
    }

    public function named(string $name): ?BackupInfo
    {
        return BackupPolicy::isValidName($name) ? $this->load($name) : null;
    }

    public function latest(): ?BackupInfo
    {
        return $this->all()[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $info
     */
    public function writeInfo(string $name, array $info): void
    {
        $this->putJson($this->infoPath($name), $info);
    }

    public function markDownloaded(BackupInfo $backup, User $user, ?CarbonInterface $at = null): void
    {
        $at = CarbonImmutable::instance($at ?? CarbonImmutable::now());
        $info = $this->readJson($this->infoPath($backup->name));
        $info['downloaded_at'] = $at->toIso8601String();
        $info['downloaded_by'] = $user->name;
        $this->writeInfo($backup->name, $info);

        $this->updateState(['last_download' => [
            'name' => $backup->name,
            'at' => $at->toIso8601String(),
            'user' => $user->name,
        ]]);
    }

    /**
     * Herhangi bir yedeğin son indirilme anı (yedek sonradan silinmiş olsa da).
     */
    public function lastDownloadedAt(): ?CarbonImmutable
    {
        $at = $this->state()['last_download']['at'] ?? null;

        return is_string($at) ? CarbonImmutable::parse($at) : null;
    }

    public function lastDownloadedBy(): ?string
    {
        $user = $this->state()['last_download']['user'] ?? null;

        return is_string($user) ? $user : null;
    }

    public function delete(string $name): void
    {
        if (! BackupPolicy::isValidName($name)) {
            throw new RuntimeException('Geçersiz yedek adı.');
        }

        $this->files->delete([$this->archivePath($name), $this->infoPath($name)]);
    }

    /**
     * Süresi dolan yedekleri (BackupPolicy::KEEP_DAYS) ve yarıda kalmış eski çalışma dizinlerini siler.
     *
     * @return list<string> silinen yedek adları
     */
    public function prune(?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());
        $created = [];

        foreach ($this->all() as $backup) {
            $created[$backup->name] = $backup->createdAt;
        }

        $expired = BackupPolicy::expired($created, $now);

        foreach ($expired as $name) {
            $this->delete($name);
        }

        foreach ($this->files->directories($this->workRoot()) as $directory) {
            $run = BackupRun::load($directory);
            $touched = $run->updatedAt ?? CarbonImmutable::createFromTimestamp((int) filemtime($directory));

            if ((! $run instanceof BackupRun || ! $run->isActive()) && $touched->lessThan($now->subDays(2))) {
                $this->files->deleteDirectory($directory);
            }
        }

        return $expired;
    }

    /**
     * @return array<string, mixed>
     */
    public function state(): array
    {
        return $this->readJson($this->root().'/'.self::STATE_FILE);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function updateState(array $changes): void
    {
        $this->putJson($this->root().'/'.self::STATE_FILE, array_replace($this->state(), $changes));
    }

    private function load(string $name): ?BackupInfo
    {
        $archive = $this->archivePath($name);
        $info = $this->readJson($this->infoPath($name));

        if (! is_file($archive) || ! is_string($info['created_at'] ?? null)) {
            return null;
        }

        $tables = is_array($info['database']['tables'] ?? null) ? array_map(intval(...), $info['database']['tables']) : [];

        return new BackupInfo(
            name: $name,
            path: $archive,
            createdAt: CarbonImmutable::parse($info['created_at']),
            finishedAt: is_string($info['finished_at'] ?? null) ? CarbonImmutable::parse($info['finished_at']) : null,
            size: (int) filesize($archive),
            databaseBytes: (int) ($info['database']['bytes'] ?? 0),
            tables: $tables,
            mediaCount: (int) ($info['media']['count'] ?? 0),
            mediaBytes: (int) ($info['media']['bytes'] ?? 0),
            trigger: is_string($info['trigger'] ?? null) ? $info['trigger'] : BackupRun::TRIGGER_SCHEDULED,
            createdBy: is_string($info['created_by'] ?? null) ? $info['created_by'] : null,
            downloadedAt: is_string($info['downloaded_at'] ?? null) ? CarbonImmutable::parse($info['downloaded_at']) : null,
            downloadedBy: is_string($info['downloaded_by'] ?? null) ? $info['downloaded_by'] : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function putJson(string $path, array $data): void
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $temporary = $path.'.tmp';

        if (file_put_contents($temporary, $json) === false || ! rename($temporary, $path)) {
            throw new RuntimeException('Yedek bilgisi yazılamadı.');
        }
    }
}
