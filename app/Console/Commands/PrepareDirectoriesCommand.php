<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\RuntimeDirectories;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:prepare-directories')]
#[Description('Storage dizinlerini, public/media dizinini ve PHP\'yi kapatan medya .htaccess dosyasını hazırlar')]
final class PrepareDirectoriesCommand extends Command
{
    public function handle(RuntimeDirectories $directories): int
    {
        $touched = $directories->prepare();

        if ($touched === []) {
            $this->components->info('Dizinler zaten hazır.');

            return self::SUCCESS;
        }

        foreach ($touched as $path) {
            $this->components->twoColumnDetail($path, '<fg=green>hazır</>');
        }

        return self::SUCCESS;
    }
}
