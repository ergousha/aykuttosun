<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Publishing\ContentStatus;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use App\Support\DailyWisdom\WisdomCalendar;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `gunluk-hikmet`: günlük hikmet ve söz senaryolarının verisi (C1/C4). Her çağrı veritabanını sıfırlayıp
 * BÜTÜN veriyi yeniden kurar; adımlar biriken parametreleri her seferinde tam gönderir. Parametreler:
 *
 *   ayetler   [{metin, kaynak, gun?}]          gun: "2026-11-25" → o günün takvimine atanır
 *   hadisler  [{metin, kaynak, giris?, gun?}]
 *   sozler    [{metin, gun?, durum?}]          durum: published (varsayılan) | draft
 *   hesap     {email, role}                    panel kullanıcısı (PanelUserSeeder ile aynı)
 *
 * Kayıtlar 2026-01-01'de yayımlanmış sayılır (senaryolar saati bundan sonraya dondurur).
 * Yanıt: veri.sozler / veri.ayetler (metin → kimlik), veri.email, veri.password.
 */
final class GunlukHikmetSeeder extends ScenarioSeeder
{
    public const string PUBLISHED_AT = '2026-01-01 00:00:00';

    public function run(): void
    {
        $calendar = app(WisdomCalendar::class);
        $published = Carbon::parse(self::PUBLISHED_AT, 'UTC');
        $ids = ['ayetler' => [], 'hadisler' => [], 'sozler' => []];

        foreach ($this->items('ayetler') as $item) {
            $verse = Verse::query()->create([
                'text' => $item['metin'],
                ...Verse::sourceAttributes($item['kaynak'] ?? 'Bakara Sûresi, 255'),
                'status' => ContentStatus::Published,
                'published_at' => $published,
            ]);
            $ids['ayetler'][$verse->text] = $verse->id;
            $this->assign($calendar, WisdomKind::Verse, $verse->id, $item['gun'] ?? null);
        }

        foreach ($this->items('hadisler') as $item) {
            $hadith = Hadith::query()->create([
                'intro' => $item['giris'] ?? null,
                'text' => $item['metin'],
                'source' => $item['kaynak'] ?? '',
                'status' => ContentStatus::Published,
                'published_at' => $published,
            ]);
            $ids['hadisler'][$hadith->text] = $hadith->id;
            $this->assign($calendar, WisdomKind::Hadith, $hadith->id, $item['gun'] ?? null);
        }

        foreach ($this->items('sozler') as $item) {
            $draft = ($item['durum'] ?? 'published') === 'draft';
            $saying = Saying::query()->create([
                'text' => $item['metin'],
                'status' => $draft ? ContentStatus::Draft : ContentStatus::Published,
                'published_at' => $draft ? null : $published,
            ]);
            $ids['sozler'][$saying->text] = $saying->id;
            $this->assign($calendar, WisdomKind::Saying, $saying->id, $item['gun'] ?? null);
        }

        foreach ($ids as $key => $map) {
            $this->remember($key, $map === [] ? (object) [] : $map);
        }

        $account = $this->parameters['hesap'] ?? null;

        if (is_array($account)) {
            $user = (new PanelUserSeeder)->withParameters($account);
            $user->run();

            foreach ($user->facts() as $key => $value) {
                $this->remember($key, $value);
            }
        }
    }

    /**
     * @return list<array<string, string>>
     */
    private function items(string $key): array
    {
        $items = $this->parameters[$key] ?? [];

        return is_array($items) ? array_values(array_filter($items, static fn (mixed $item): bool => is_array($item) && is_string($item['metin'] ?? null))) : [];
    }

    private function assign(WisdomCalendar $calendar, WisdomKind $kind, int $id, mixed $date): void
    {
        if (is_string($date) && $date !== '') {
            $calendar->assign($kind, $id, $date);
        }
    }
}
