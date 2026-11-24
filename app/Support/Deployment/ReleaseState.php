<?php

declare(strict_types=1);

namespace App\Support\Deployment;

use DateTimeInterface;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;

/**
 * Yayındaki sürüm (RELEASE) ile en son uygulanan sürümün kaydı.
 *
 * - RELEASE uygulama kökündedir (public_html/RELEASE). deploy.yml paketi hazırlarken içine commit kimliğini
 *   (40 karakterlik SHA) yazar; /health aynı dosyayı okur (TG-ENV-06). Depoda bu dosya yoktur.
 * - Durum dosyası storage altındadır (üretimde app-data/app/private/deploy/release-state.json); deploy'lar
 *   arasında korunur ve veritabanına bağlı değildir (migration başarısız olsa da okunabilir).
 *
 * @phpstan-type StateArray array{applied: ?string, applied_at: ?string, running: ?string, running_since: ?string, failed_release: ?string, failures: int, last_failure_at: ?string, last_error: ?string}
 */
final readonly class ReleaseState
{
    public const string RELEASE_FILE = 'RELEASE';

    public const string STATE_FILE = 'app/private/deploy/release-state.json';

    /** RELEASE içeriği bundan uzunsa geçersiz sayılır (yanlış dosya, ikili içerik). */
    private const int MAX_RELEASE_LENGTH = 200;

    private string $releaseFile;

    private string $stateFile;

    public function __construct(
        Application $app,
        private Filesystem $files,
        ?string $releaseFile = null,
        ?string $stateFile = null,
    ) {
        $this->releaseFile = $releaseFile ?? $app->basePath(self::RELEASE_FILE);
        $this->stateFile = $stateFile ?? $app->storagePath(self::STATE_FILE);
    }

    public function releaseFile(): string
    {
        return $this->releaseFile;
    }

    public function stateFile(): string
    {
        return $this->stateFile;
    }

    /**
     * RELEASE dosyasındaki sürüm (boşluklar kırpılmış). Dosya yoksa, boşsa veya geçersizse null.
     */
    public function currentRelease(): ?string
    {
        if (! $this->files->isFile($this->releaseFile)) {
            return null;
        }

        $release = trim($this->files->get($this->releaseFile));

        if ($release === '' || strlen($release) > self::MAX_RELEASE_LENGTH || preg_match('/^[\x21-\x7E]+$/', $release) !== 1) {
            return null;
        }

        return $release;
    }

    /**
     * @return StateArray
     */
    public function read(): array
    {
        $state = $this->empty();

        if (! $this->files->isFile($this->stateFile)) {
            return $state;
        }

        $decoded = json_decode($this->files->get($this->stateFile), true);

        if (! is_array($decoded)) {
            return $state;
        }

        foreach (['applied', 'applied_at', 'running', 'running_since', 'failed_release', 'last_failure_at', 'last_error'] as $key) {
            $state[$key] = is_string($decoded[$key] ?? null) ? $decoded[$key] : null;
        }

        $state['failures'] = is_int($decoded['failures'] ?? null) ? $decoded['failures'] : 0;

        return $state;
    }

    public function markRunning(string $release, DateTimeInterface $at): void
    {
        $this->write([...$this->read(), 'running' => $release, 'running_since' => $at->format(DATE_ATOM)]);
    }

    public function markApplied(string $release, DateTimeInterface $at): void
    {
        $this->write([
            ...$this->empty(),
            'applied' => $release,
            'applied_at' => $at->format(DATE_ATOM),
        ]);
    }

    public function markFailed(string $release, string $error, DateTimeInterface $at): void
    {
        $state = $this->read();

        $this->write([
            ...$state,
            'running' => null,
            'running_since' => null,
            'failed_release' => $release,
            'failures' => $state['failed_release'] === $release ? $state['failures'] + 1 : 1,
            'last_failure_at' => $at->format(DATE_ATOM),
            'last_error' => mb_substr($error, 0, 2000),
        ]);
    }

    /**
     * @return StateArray
     */
    private function empty(): array
    {
        return [
            'applied' => null,
            'applied_at' => null,
            'running' => null,
            'running_since' => null,
            'failed_release' => null,
            'failures' => 0,
            'last_failure_at' => null,
            'last_error' => null,
        ];
    }

    /**
     * @param  StateArray  $state
     */
    private function write(array $state): void
    {
        $directory = dirname($this->stateFile);

        if (! $this->files->isDirectory($directory)) {
            $this->files->makeDirectory($directory, 0755, true);
        }

        // replace(): geçici dosyaya yazıp rename eder; yarım yazılmış durum dosyası oluşmaz.
        $this->files->replace($this->stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
    }
}
