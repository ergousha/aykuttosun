<?php

declare(strict_types=1);

use App\Domain\Access\RoleName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Roller (docs/uygulama-plani.md §4.9): editor, admin. Rol satırları başvuru verisidir; üretimde seeder
| çalıştırılmadan da var olsunlar diye migration içinde eklenir (RoleSeeder aynı işi tekrar edilebilir yapar).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 32)->unique();
            $table->string('label', 64);
            $table->timestamps();
        });

        $now = now();

        DB::table('roles')->insert(array_map(
            static fn (RoleName $role): array => [
                'name' => $role->value,
                'label' => $role->getLabel(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            RoleName::cases(),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
