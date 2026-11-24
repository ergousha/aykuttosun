<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Deployment\PostDeploy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Deploy sonrası adımların elle çalıştırılması (SSH ile sunucuda veya yerelde deneme için).
 * Normalde zamanlayıcı bu adımları her dakika kendisi denetler (routes/console.php, "post-deploy").
 */
#[Signature('app:post-deploy {--force : Sürüm uygulanmış veya deneme sınırı dolmuş olsa da adımları çalıştırır}')]
#[Description('RELEASE değiştiyse bakım modu, migrate, önbellekler ve tam sayfa önbelleği adımlarını çalıştırır')]
final class PostDeployCommand extends Command
{
    public function handle(PostDeploy $postDeploy): int
    {
        $result = $postDeploy->run(force: (bool) $this->option('force'));

        if ($result->isFailure()) {
            $this->components->error($result->message);

            return self::FAILURE;
        }

        $this->components->info($result->message);

        return self::SUCCESS;
    }
}
