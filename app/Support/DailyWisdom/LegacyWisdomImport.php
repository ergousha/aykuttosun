<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\Publishing\ContentStatus;
use App\Domain\Sayings\SayingText;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use JsonException;

/**
 * Eski sitenin (database/legacy/data.js, window.TD) günlük hikmet ve söz verisinin kayıpsız aktarımı
 * (C1/C4; asıl aktarım D4'te bunu kullanır). Alan eşlemesi docs/kararlar.md K-C1-08 / K-C4-08'dedir:
 *
 *   TD.ayet.metin → verses.text          TD.ayet.kaynak → surah_name/surah_number/ayah + legacy_source (ham)
 *   TD.hadis.giris → hadiths.intro       TD.hadis.metin → hadiths.text      TD.hadis.kaynak → hadiths.source
 *   TD.sozler[i] → sayings.text (sort_order = i + 1)
 *   TD.gununSozu → sayings.text (havuzda yoksa sona eklenir) + o günün takvim satırında saying_id
 *
 * Tekrar çalıştırılabilir: aynı metinli kayıt (çöp kutusundakiler dahil) varsa yenisi oluşturulmaz ve var
 * olanın üzerine yazılmaz.
 */
final class LegacyWisdomImport
{
    /**
     * @return array{ayet: array{kaynak: string, metin: string}|null, hadis: array{kaynak: string, giris: string, metin: string}|null, sozler: list<string>, gununSozu: string|null}
     */
    public function read(string $path): array
    {
        $empty = ['ayet' => null, 'hadis' => null, 'sozler' => [], 'gununSozu' => null];
        $source = is_file($path) ? (string) file_get_contents($path) : '';
        $start = strpos($source, '{');

        if ($start === false) {
            return $empty;
        }

        try {
            $data = json_decode(rtrim(trim(substr($source, $start)), ';'), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $empty;
        }

        if (! is_array($data)) {
            return $empty;
        }

        $ayet = is_array($data['ayet'] ?? null) ? $data['ayet'] : [];
        $hadis = is_array($data['hadis'] ?? null) ? $data['hadis'] : [];

        return [
            'ayet' => is_string($ayet['metin'] ?? null) ? ['kaynak' => $this->string($ayet['kaynak'] ?? ''), 'metin' => $ayet['metin']] : null,
            'hadis' => is_string($hadis['metin'] ?? null)
                ? ['kaynak' => $this->string($hadis['kaynak'] ?? ''), 'giris' => $this->string($hadis['giris'] ?? ''), 'metin' => $hadis['metin']]
                : null,
            'sozler' => array_values(array_filter(is_array($data['sozler'] ?? null) ? $data['sozler'] : [], is_string(...))),
            'gununSozu' => is_string($data['gununSozu'] ?? null) && trim($data['gununSozu']) !== '' ? $data['gununSozu'] : null,
        ];
    }

    /**
     * @param  array{kaynak: string, metin: string}  $ayet
     */
    public function verse(array $ayet, ?DateTimeInterface $publishedAt = null): Verse
    {
        // Harmanlama (utf8mb4_unicode_ci) şapka/büyük harf farkını görmez; birebir karşılaştırma PHP'de.
        $existing = Verse::query()->withTrashed()->where('text', $ayet['metin'])->get()->first(fn (Verse $verse): bool => $verse->text === $ayet['metin']);

        if ($existing instanceof Verse) {
            return $existing;
        }

        return Verse::query()->create([
            'text' => $ayet['metin'],
            ...Verse::sourceAttributes($ayet['kaynak']),
            'status' => ContentStatus::Published,
            'published_at' => $publishedAt ?? Carbon::now(),
        ]);
    }

    /**
     * @param  array{kaynak: string, giris?: string, metin: string}  $hadis
     */
    public function hadith(array $hadis, ?DateTimeInterface $publishedAt = null): Hadith
    {
        $existing = Hadith::query()->withTrashed()->where('text', $hadis['metin'])->get()->first(fn (Hadith $hadith): bool => $hadith->text === $hadis['metin']);

        if ($existing instanceof Hadith) {
            return $existing;
        }

        $intro = trim($hadis['giris'] ?? '');

        return Hadith::query()->create([
            'intro' => $intro === '' ? null : $intro,
            'text' => $hadis['metin'],
            'source' => trim($hadis['kaynak']),
            'status' => ContentStatus::Published,
            'published_at' => $publishedAt ?? Carbon::now(),
        ]);
    }

    /**
     * Sözleri sırasıyla ekler; var olanları atlar.
     *
     * @param  list<string>  $texts
     * @return list<Saying> her metnin kaydı (yeni veya var olan), aynı sırayla
     */
    public function sayings(array $texts, ?DateTimeInterface $publishedAt = null): array
    {
        $sayings = [];

        foreach ($texts as $text) {
            $sayings[] = $this->saying($text, $publishedAt);
        }

        return $sayings;
    }

    public function saying(string $text, ?DateTimeInterface $publishedAt = null): Saying
    {
        $clean = SayingText::clean($text);
        $existing = Saying::query()->withTrashed()->where('fingerprint', SayingText::fingerprint($clean))->get()
            ->first(fn (Saying $saying): bool => $saying->text === $clean);

        if ($existing instanceof Saying) {
            return $existing;
        }

        return Saying::query()->create([
            'text' => $text,
            'status' => ContentStatus::Published,
            'published_at' => $publishedAt ?? Carbon::now(),
        ]);
    }

    private function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
