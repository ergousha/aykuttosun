<?php

declare(strict_types=1);

namespace Tests\Senaryo\Http;

use App\Domain\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\Senaryo\ScenarioDatabase;
use Tests\Senaryo\ScenarioSeeder;

/**
 * POST /_test/seed/{senaryo} — yalnızca APP_ENV=testing (routes/site/_testing.php).
 * Veritabanını sıfırlar, başvuru verisini kurar ve senaryonun tohumunu çalıştırır.
 */
final readonly class SeedController
{
    public function __construct(private ScenarioDatabase $database) {}

    public function __invoke(Request $request, string $scenario): JsonResponse
    {
        $class = 'Tests\\Senaryo\\Seeders\\'.Str::studly($scenario).'Seeder';

        if (! class_exists($class) || ! is_subclass_of($class, ScenarioSeeder::class)) {
            return new JsonResponse(['hata' => sprintf('"%s" adlı senaryo tohumu yok (%s).', $scenario, $class)], 404);
        }

        $this->database->reset();

        /** @var ScenarioSeeder $seeder */
        $seeder = app($class);
        /** @var array<string, mixed> $parameters */
        $parameters = $request->json()->all();
        $seeder->withParameters($parameters);

        AuditLogger::withoutLogging(static fn () => $seeder->run());

        return new JsonResponse([
            'senaryo' => $scenario,
            'veritabani' => $this->database->databaseName(),
            'veri' => $seeder->facts(),
        ]);
    }
}
