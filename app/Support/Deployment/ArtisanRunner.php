<?php

declare(strict_types=1);

namespace App\Support\Deployment;

use Illuminate\Container\Attributes\Bind;

/**
 * Artisan komutlarını AYNI PHP süreci içinde çalıştırır (TG-ARC-01: exec/proc_open yok).
 * Deploy sonrası adımlar bu arayüzü kullanır; testler kaydedici bir sahte uygulama bağlar.
 */
#[Bind(KernelArtisanRunner::class)]
interface ArtisanRunner
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    public function call(string $command, array $parameters = []): ArtisanResult;
}
