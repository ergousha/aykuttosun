<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Operations\OperationSettings;
use App\Domain\Settings\Settings;
use Illuminate\Database\Seeder;

/**
 * Operasyon (Dalga D3; docs/kararlar.md K-D3-…): tam sayfa önbelleği ve çöp kutusu saklama süresi ayarlarının
 * varsayılanları. Var olan değere dokunmaz; her ortamda ve tekrar tekrar güvenle çalışır. Örnek veri üretmez.
 */
class OperasyonSeeder extends Seeder
{
    public function run(Settings $settings): void
    {
        foreach (OperationSettings::DEFAULTS as $key => $value) {
            $settings->setDefault($key, $value);
        }
    }
}
