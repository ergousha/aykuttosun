<?php

declare(strict_types=1);

use App\Domain\WhatsApp\TemplateCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| WhatsApp mesaj şablonları (İG §4.7.4, TG §5 "Mesajlaşma"; docs/kararlar.md K-D2-01).
|
| Meta yalnızca onaylı şablonla ilk mesaja izin verir: `name` + `language` Meta'daki şablonun adı ve dil kodudur;
| `variables` gövdedeki {{1}}, {{2}} … yer tutucularına sırasıyla konacak değerlerin kaynağıdır
| (App\Domain\WhatsApp\TemplateVariable). `body` Meta'da onaylanan metnin kopyasıdır (yalnızca panel önizlemesi;
| Meta'ya gönderilmez). `type` amacı belirtir ve mükerrerlik anahtarının parçasıdır (TG-DB-08).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', static function (Blueprint $table): void {
            $table->id();
            $table->string('label', 120);
            $table->string('name', 191);
            $table->string('language', 15)->default('tr');
            $table->string('category', 20)->default(TemplateCategory::Utility->value);
            $table->string('type', 32);
            $table->json('variables');
            $table->text('body')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['name', 'language']);
            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};
