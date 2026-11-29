<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Carbon\CarbonImmutable;
use JsonException;
use RuntimeException;

/**
 * Süren (veya yarıda kalan) bir yedeğin durumu: app-data/backups/.calisma/<ad>/durum.json. Yedek dakikalık
 * zamanlayıcı adımlarına bölündüğü için her adım bu durumu okuyup kaldığı yerden sürdürür (docs/kararlar.md K-D3-04).
 */
final class BackupRun
{
    public const string TRIGGER_SCHEDULED = 'scheduled';

    public const string TRIGGER_MANUAL = 'manual';

    public const string PHASE_DATABASE = 'database';

    public const string PHASE_MEDIA_LIST = 'media-list';

    public const string PHASE_MEDIA = 'media';

    public const string PHASE_FINALIZE = 'finalize';

    public const string PHASE_DONE = 'done';

    public const string PHASE_FAILED = 'failed';

    public const string STATE_FILE = 'durum.json';

    public const string FILES_FILE = 'dosyalar.json';

    public const string ARCHIVE_FILE = 'yedek.tar.part';

    public string $phase = self::PHASE_DATABASE;

    public int $tarSize = 0;

    /** @var array<string, int> */
    public array $tables = [];

    public int $databaseBytes = 0;

    public int $mediaTotal = 0;

    public int $mediaNext = 0;

    public int $mediaBytes = 0;

    public int $mediaSkipped = 0;

    public ?string $error = null;

    public ?CarbonImmutable $updatedAt = null;

    public function __construct(
        public readonly string $name,
        public readonly string $directory,
        public readonly string $trigger,
        public readonly CarbonImmutable $startedAt,
        public readonly ?int $userId = null,
        public readonly ?string $userName = null,
    ) {}

    public function isActive(): bool
    {
        return ! in_array($this->phase, [self::PHASE_DONE, self::PHASE_FAILED], true);
    }

    public function archivePath(): string
    {
        return $this->directory.'/'.self::ARCHIVE_FILE;
    }

    public function filesPath(): string
    {
        return $this->directory.'/'.self::FILES_FILE;
    }

    public function phaseLabel(): string
    {
        return match ($this->phase) {
            self::PHASE_DATABASE => 'Veritabanı dökülüyor',
            self::PHASE_MEDIA_LIST, self::PHASE_MEDIA => sprintf('Medya arşivleniyor (%d / %d dosya)', $this->mediaNext, $this->mediaTotal),
            self::PHASE_FINALIZE => 'Tamamlanıyor',
            self::PHASE_DONE => 'Tamamlandı',
            default => 'Başarısız',
        };
    }

    public function save(): void
    {
        $this->updatedAt = CarbonImmutable::now();

        $json = json_encode([
            'name' => $this->name,
            'trigger' => $this->trigger,
            'started_at' => $this->startedAt->toIso8601String(),
            'updated_at' => $this->updatedAt->toIso8601String(),
            'user_id' => $this->userId,
            'user_name' => $this->userName,
            'phase' => $this->phase,
            'tar_size' => $this->tarSize,
            'tables' => $this->tables,
            'database_bytes' => $this->databaseBytes,
            'media_total' => $this->mediaTotal,
            'media_next' => $this->mediaNext,
            'media_bytes' => $this->mediaBytes,
            'media_skipped' => $this->mediaSkipped,
            'error' => $this->error,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        // Önce geçici dosyaya, sonra yeniden adlandırma: yarıda kesilen yazma durumu bozmasın.
        $temporary = $this->directory.'/'.self::STATE_FILE.'.tmp';

        if (file_put_contents($temporary, $json) === false || ! rename($temporary, $this->directory.'/'.self::STATE_FILE)) {
            throw new RuntimeException('Yedek durumu yazılamadı.');
        }
    }

    public static function load(string $directory): ?self
    {
        $path = $directory.'/'.self::STATE_FILE;

        if (! is_file($path)) {
            return null;
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data) || ! is_string($data['name'] ?? null) || ! is_string($data['started_at'] ?? null)) {
            return null;
        }

        $run = new self(
            $data['name'],
            $directory,
            is_string($data['trigger'] ?? null) ? $data['trigger'] : self::TRIGGER_SCHEDULED,
            CarbonImmutable::parse($data['started_at']),
            is_int($data['user_id'] ?? null) ? $data['user_id'] : null,
            is_string($data['user_name'] ?? null) ? $data['user_name'] : null,
        );

        $run->phase = is_string($data['phase'] ?? null) ? $data['phase'] : self::PHASE_FAILED;
        $run->tarSize = (int) ($data['tar_size'] ?? 0);
        $run->tables = is_array($data['tables'] ?? null) ? array_map(intval(...), $data['tables']) : [];
        $run->databaseBytes = (int) ($data['database_bytes'] ?? 0);
        $run->mediaTotal = (int) ($data['media_total'] ?? 0);
        $run->mediaNext = (int) ($data['media_next'] ?? 0);
        $run->mediaBytes = (int) ($data['media_bytes'] ?? 0);
        $run->mediaSkipped = (int) ($data['media_skipped'] ?? 0);
        $run->error = is_string($data['error'] ?? null) ? $data['error'] : null;
        $run->updatedAt = is_string($data['updated_at'] ?? null) ? CarbonImmutable::parse($data['updated_at']) : null;

        return $run;
    }
}
