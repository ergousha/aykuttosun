<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sabit sayfalar (C7, İG §4.8): biyografi, iletişim, uygulama rehberi (sistem sayfaları, şablon başına tek kayıt,
 * eski adresleriyle) ve panelden eklenen genel sayfalar. Şablona özgü alanlar "fields" JSON'unda (App\Domain\Pages
 * değer nesneleri), genel sayfaların gövdesi "body" içerik bloklarındadır (docs/kararlar.md K-C7-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', static function (Blueprint $table): void {
            $table->id();
            $table->string('template', 16)->index();
            $table->string('title');
            $table->string('nav_label', 120)->nullable();
            $table->string('subtitle', 500)->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->json('fields')->nullable();
            $table->json('body')->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }
};
