<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\RoleName;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Rolleri (editor, admin) oluşturur veya etiketlerini günceller. Migration da aynı satırları ekler; bu
 * tohum tekrar çalıştırılabilir.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (RoleName::cases() as $role) {
            Role::query()->updateOrCreate(['name' => $role->value], ['label' => $role->getLabel()]);
        }
    }
}
