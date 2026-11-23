<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Yerel geliştirme kullanıcıları. Bilgiler SAHTEDİR ve README'de yazılıdır; DatabaseSeeder bu tohumu
 * yalnızca local/testing ortamında çalıştırır.
 */
class DevelopmentUserSeeder extends Seeder
{
    /** @var array<string, array{name: string, email: string, password: string}> */
    public const array USERS = [
        'admin' => ['name' => 'Yerel Yönetici', 'email' => 'admin@aykuttosun.test', 'password' => 'yerel-admin-parola'],
        'editor' => ['name' => 'Yerel Editör', 'email' => 'editor@aykuttosun.test', 'password' => 'yerel-editor-parola'],
    ];

    public function run(): void
    {
        foreach (self::USERS as $role => $user) {
            User::query()->updateOrCreate(['email' => $user['email']], [
                'name' => $user['name'],
                'password' => $user['password'],
                'role_id' => Role::idFor(RoleName::from($role)),
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        }
    }
}
