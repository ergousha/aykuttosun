<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Site menüleri (TG-APP-20). Her konumun (App\Domain\Site\MenuLocation: header, drawer, tabbar, footer) tek
| bir menüsü vardır. Öğeler menu_items tablosunda, iki düzeyli (üst öğe + alt öğeler) ve sıralıdır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->string('location', 32)->unique();
            $table->string('name', 120);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};
