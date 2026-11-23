<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| YALNIZCA TEST: çekirdek trait'lerini (HasPublication, HasRevisions, Auditable, HasTurkishSlug,
| HasSearchText, TracksAuthors) gerçek MariaDB üzerinde denemek için. Uygulama migration'larında yoktur.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->json('body')->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_articles');
    }
};
