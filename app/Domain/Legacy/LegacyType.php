<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Aktarılan kayıt türleri (TG-DB-12 raporunun satırları). Sıra aktarım sırasıdır: önce medya (kapak, PDF, portre ve
 * logolar), sonra ayarlar, kanallar, sayfalar ve içerikler; etkinlik sohbet serisine, eser seriye, takvim âyet/hadis/
 * söze bağlanır; ana sayfa Okuma Köşesi (vitrin) en sonda, eski ana sayfanın üç yazısına bağlanır (K-DD-05).
 * Değer `aktar:hepsi --tur=` seçeneğinde ve aktarım kayıtlarında (legacy_imports.type) kullanılır.
 */
enum LegacyType: string
{
    case Media = 'medya';
    case Setting = 'ayar';
    case ContactChannel = 'iletisim-kanali';
    case Page = 'sayfa';
    case Verse = 'ayet';
    case Hadith = 'hadis';
    case Saying = 'soz';
    case DailyWisdom = 'gunluk-takvim';
    case TalkSeries = 'sohbet-serisi';
    case BookSeries = 'kulliyat-serisi';
    case Book = 'eser';
    case Article = 'makale';
    case Essay = 'deneme';
    case Poem = 'siir';
    case Event = 'etkinlik';
    case HomeShowcase = 'vitrin';

    public function label(): string
    {
        return match ($this) {
            self::Media => 'Medya',
            self::Setting => 'Site ayarları',
            self::ContactChannel => 'İletişim kanalları',
            self::Page => 'Sabit sayfalar',
            self::Verse => 'Âyetler',
            self::Hadith => 'Hadisler',
            self::Saying => 'Sözler',
            self::DailyWisdom => 'Günlük hikmet takvimi',
            self::TalkSeries => 'Sohbet serileri',
            self::BookSeries => 'Külliyat serileri',
            self::Book => 'Eserler (risaleler)',
            self::Article => 'Makaleler',
            self::Essay => 'Denemeler',
            self::Poem => 'Şiirler',
            self::Event => 'Etkinlikler',
            self::HomeShowcase => 'Ana sayfa Okuma Köşesi',
        };
    }

    /**
     * Bu türün kayıtlarının bağlandığı türler. Seçilen türlerle birlikte aktarılır (eksik bağ kalmaz).
     *
     * @return list<self>
     */
    public function requires(): array
    {
        return match ($this) {
            self::Page, self::Article => [self::Media],
            self::DailyWisdom => [self::Verse, self::Hadith, self::Saying],
            self::Book => [self::Media, self::BookSeries],
            self::Event => [self::TalkSeries],
            self::HomeShowcase => [self::Article, self::Essay, self::Poem],
            default => [],
        };
    }

    /**
     * Seçilen türler, bağlı oldukları türlerle birlikte, aktarım sırasıyla.
     *
     * @param  list<self>  $selected  boşsa hepsi
     * @return list<self>
     */
    public static function withDependencies(array $selected): array
    {
        if ($selected === []) {
            return self::cases();
        }

        $needed = [];
        $queue = $selected;

        while ($queue !== []) {
            $type = array_shift($queue);

            if (isset($needed[$type->value])) {
                continue;
            }

            $needed[$type->value] = true;
            array_push($queue, ...$type->requires());
        }

        return array_values(array_filter(self::cases(), static fn (self $type): bool => isset($needed[$type->value])));
    }

    /**
     * "makale, deneme" → [Article, Essay]; bilinmeyen ad Türkçe iletiyle reddedilir.
     *
     * @param  list<string>  $names
     * @return list<self>
     *
     * @throws LegacySourceError
     */
    public static function parseList(array $names): array
    {
        $types = [];

        foreach ($names as $name) {
            foreach (preg_split('/[\s,]+/', $name) ?: [] as $part) {
                if ($part === '') {
                    continue;
                }

                $type = self::tryFrom(mb_strtolower($part));

                if ($type === null) {
                    throw new LegacySourceError('Bilinmeyen aktarım türü: "'.$part.'". Geçerli türler: '.implode(', ', array_map(static fn (self $case): string => $case->value, self::cases())).'.');
                }

                $types[$type->value] = $type;
            }
        }

        return array_values($types);
    }
}
