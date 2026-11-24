<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use Tests\Senaryo\ScenarioSeeder;

/**
 * `empty`: yalnızca sıfırlama ve başvuru verisi (roller, ayarlar). Cypress her senaryodan önce bunu çağırır.
 */
final class EmptySeeder extends ScenarioSeeder
{
    public function run(): void {}
}
