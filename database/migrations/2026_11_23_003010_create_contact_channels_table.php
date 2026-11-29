<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| İletişim kanalları (TG-APP-20, İG 4.8). group (App\Domain\Site\ContactGroup): iletişim sayfasının iki sütunu
| (Tefekkür Denizi İrfan Okulu, Aykut Tosun). type (App\Domain\Site\ContactChannelType) simgeyi ve rengi belirler.
| handle: kartta görünen kısa metin (numara, @hesap, e-posta). url boşsa telefon/e-posta için türetilir.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('group', 32);
            $table->string('type', 32);
            $table->string('label', 120);
            $table->string('handle', 255)->nullable();
            $table->string('url', 500)->nullable();
            $table->boolean('show_in_footer')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['group', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_channels');
    }
};
