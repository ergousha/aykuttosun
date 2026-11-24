<?php

declare(strict_types=1);

namespace Tests\Support\Deployment;

use App\Support\Deployment\ArtisanResult;
use App\Support\Deployment\ArtisanRunner;
use Illuminate\Contracts\Foundation\Application;

/**
 * Deploy sonrası adım testleri için sahte Artisan: çağrıları kaydeder, `down`/`up` için bakım modunu
 * gerçekten açıp kapatır ve istenen komutu başarısız yapabilir.
 */
final class RecordingArtisanRunner implements ArtisanRunner
{
    /** @var list<array{command: string, parameters: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, int> komut => çıkış kodu */
    private array $failures = [];

    public function __construct(private readonly Application $app) {}

    public function failOn(string $command, int $exitCode = 1): self
    {
        $this->failures[$command] = $exitCode;

        return $this;
    }

    public function succeedOn(string $command): self
    {
        unset($this->failures[$command]);

        return $this;
    }

    /**
     * @return list<string>
     */
    public function commands(): array
    {
        return array_map(static fn (array $call): string => $call['command'], $this->calls);
    }

    public function reset(): void
    {
        $this->calls = [];
    }

    public function call(string $command, array $parameters = []): ArtisanResult
    {
        $this->calls[] = ['command' => $command, 'parameters' => $parameters];

        if (isset($this->failures[$command])) {
            return new ArtisanResult($this->failures[$command], $command.' başarısız (sahte)');
        }

        if ($command === 'down') {
            $this->app->maintenanceMode()->activate(['time' => time()]);
        }

        if ($command === 'up') {
            $this->app->maintenanceMode()->deactivate();
        }

        return new ArtisanResult(0, '');
    }
}
