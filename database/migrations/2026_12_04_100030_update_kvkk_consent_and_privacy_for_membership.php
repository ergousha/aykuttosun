<?php

declare(strict_types=1);

use App\Domain\Events\EventSettings;
use App\Support\Events\ConsentRecorder;
use Database\Seeders\Modules\EtkinlikSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| KVKK aydınlatma ve açık rıza metninin site üyeliği, e-posta doğrulaması, e-posta bildirimleri ve site içi Zoom
| katılımına uygun şekilde güncellenmesi (#64).
|
| - Yeni kurulumlarda tablolar boştur; EtkinlikSeeder güncel metni ilk sürüm (v1) olarak ekler.
| - Mevcut kurulumlarda yalnızca hâlâ eski varsayılan metni taşıyan kayıtlar güncellenir (editörün özelleştirdiği
|   metne dokunulmaz); consent_texts yalnızca eklenir (TG-SEC-14).
*/
return new class extends Migration
{
    private const array LEGACY_CONSENT_TEXTS = [
        'Etkinlik katılım bilgilendirmelerinin tarafıma iletilmesini ve kişisel verilerimin bu kapsamda işlenmesini kabul ediyorum. Aydınlatma Metni’ni okudum.',
        'Etkinlik katılım bilgilendirmelerinin WhatsApp üzerinden tarafıma iletilmesini ve kişisel verilerimin bu kapsamda işlenmesini kabul ediyorum. Aydınlatma Metni’ni okudum.',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('pages') || ! Schema::hasTable('consent_texts')) {
            return;
        }

        $privacyPage = DB::table('pages')->where('slug', EventSettings::PRIVACY_PAGE_DEFAULT_SLUG)->first();

        if ($privacyPage !== null) {
            $body = is_string($privacyPage->body ?? null) ? $privacyPage->body : '';

            if (str_contains($body, 'WhatsApp') || str_contains($body, 'etkinlik katılım talebi formu ile toplanan kişisel verilerin')) {
                DB::table('pages')->where('id', $privacyPage->id)->update([
                    'subtitle' => EtkinlikSeeder::PRIVACY_SUBTITLE,
                    'body' => json_encode(EtkinlikSeeder::defaultPrivacyBody(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'updated_at' => Carbon::now(),
                ]);
            }
        }

        $latest = DB::table('consent_texts')->orderByDesc('id')->first();

        if ($latest === null) {
            return;
        }

        $currentText = is_string($latest->checkbox_text ?? null) ? $latest->checkbox_text : '';

        if (! in_array($currentText, self::LEGACY_CONSENT_TEXTS, true)) {
            return;
        }

        /** @var list<string> $versions */
        $versions = DB::table('consent_texts')->pluck('version')->map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '')->all();

        DB::table('consent_texts')->insert([
            'version' => ConsentRecorder::nextVersion($versions),
            'checkbox_text' => EtkinlikSeeder::CONSENT_TEXT,
            'privacy_page_id' => $privacyPage !== null ? $privacyPage->id : $latest->privacy_page_id,
            'privacy_page_revision' => $latest->privacy_page_revision,
            'created_by' => null,
            'created_at' => Carbon::now(),
        ]);
    }

    public function down(): void
    {
        // Açık rıza sürümleri yalnızca eklenir (TG-SEC-14); geri almada veri kaybına yol açmamak için dokunulmaz.
    }
};
