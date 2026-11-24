<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Menü öğeleri. link_type (App\Domain\Site\MenuLinkType): url (site içi yol veya dış adres), route (adlandırılmış
| site rotası), group (bağlantısız grup başlığı; alt öğeleri altında listelenir). match_paths: öğenin "etkin"
| sayılacağı ek yol önekleri (ör. "Yazılar" için /makale, /deneme).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('label', 120);
            $table->string('link_type', 16)->default('url');
            $table->string('url', 500)->nullable();
            $table->string('route_name', 120)->nullable();
            $table->string('icon', 32)->nullable();
            $table->json('match_paths')->nullable();
            $table->boolean('opens_in_new_tab')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['menu_id', 'parent_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
