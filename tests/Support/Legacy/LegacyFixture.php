<?php

declare(strict_types=1);

namespace Tests\Support\Legacy;

use App\Domain\Legacy\LegacyDataset;

/**
 * Testlerin eski verisi: depodaki gerçek database/legacy dosyaları (TG-DB-12 "fixture = gerçek eski veri").
 * safeDataset() yalnızca iletişim telefonunu test numarasına çevirir (TG-TST-06: testlerde gerçek telefon
 * numarası kullanılmaz); başka her şey gerçek veridir.
 */
final class LegacyFixture
{
    public const string TEST_PHONE = '0555 000 00 01';

    public static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function file(string $name): string
    {
        return (string) file_get_contents(self::root().'/database/legacy/'.$name);
    }

    public static function dataset(): LegacyDataset
    {
        return LegacyDataset::fromFiles(self::root().'/database/legacy/data.js', self::root().'/database/legacy/risaleler.js');
    }

    public static function safeDataset(): LegacyDataset
    {
        $dataset = self::dataset();
        $contact = $dataset->map('iletisim');

        return $dataset->with('iletisim', [
            ...$contact,
            'tel' => self::TEST_PHONE,
            'telHref' => 'tel:+905550000001',
            'whatsapp' => 'https://api.whatsapp.com/send?phone=905550000001',
        ]);
    }
}
