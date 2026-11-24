<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Access\RoleName;
use App\Models\Role;
use App\Models\User;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `panel-user`: bir panel kullanıcısı. Parametreler (hepsi isteğe bağlı):
 *   email    varsayılan editor@ornek.test
 *   role     editor | admin (varsayılan editor)
 *   password varsayılan PASSWORD
 *   name     varsayılan "Senaryo Editörü"
 *   active   varsayılan true
 * Yanıt: veri.email, veri.password, veri.role
 */
final class PanelUserSeeder extends ScenarioSeeder
{
    /** Sahte, yalnızca senaryolarda; parola kuralını (en az 12 karakter, TG-SEC-01) karşılar. */
    public const string PASSWORD = 'Senaryo-Parola-2026!';

    public function run(): void
    {
        $role = RoleName::tryFrom($this->string('role', RoleName::Editor->value)) ?? RoleName::Editor;
        $email = $this->string('email', 'editor@ornek.test');
        $password = $this->string('password', self::PASSWORD);

        User::query()->updateOrCreate(['email' => $email], [
            'name' => $this->string('name', $role === RoleName::Admin ? 'Senaryo Yöneticisi' : 'Senaryo Editörü'),
            'password' => $password,
            'role_id' => Role::idFor($role),
            'is_active' => $this->bool('active', true),
            'email_verified_at' => now(),
        ]);

        $this->remember('email', $email);
        $this->remember('password', $password);
        $this->remember('role', $role->value);
    }
}
