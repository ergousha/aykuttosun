<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Collator;
use libphonenumber\PhoneNumberUtil;
use Locale;

/**
 * Katılım talebi formundaki "ülke kodu" seçimi (İG §4.7.2: "ülke kodu seçimiyle birlikte zorunlu"). Seçenekler
 * libphonenumber'ın desteklediği bölgelerdir; adlar intl ile Türkçe, Türkçe alfabe sırasıyla; Türkiye ve yurt dışında
 * en çok bulunulan ülkeler başta. Değer bölge kodudur ("TR", "DE"); PhoneNumber::parseMobile($girdi, $bölge) ülke kodsuz
 * yazılan numarayı bu bölgeye göre okur, "+49 …" veya "0049 …" ile yazılan numarada seçim önemsizdir.
 */
final class PhoneCountries
{
    /** Listenin başında, bu sırayla (ayrı bir "Sık kullanılanlar" grubu). */
    public const array PREFERRED = ['TR', 'DE', 'NL', 'FR', 'AT', 'BE', 'GB', 'CH', 'AZ', 'US'];

    /**
     * @return array<string, string> bölge kodu → "Türkiye (+90)"
     */
    public static function preferred(): array
    {
        $options = [];

        foreach (self::PREFERRED as $region) {
            $options[$region] = self::label($region);
        }

        return $options;
    }

    /**
     * Sık kullanılanlar dışındaki bütün bölgeler, Türkçe ada göre sıralı.
     *
     * @return array<string, string>
     */
    public static function others(): array
    {
        $options = [];

        foreach (PhoneNumberUtil::getInstance()->getSupportedRegions() as $region) {
            if (! in_array($region, self::PREFERRED, true)) {
                $options[$region] = self::label($region);
            }
        }

        $collator = new Collator('tr_TR');
        uasort($options, static fn (string $a, string $b): int => (int) $collator->compare($a, $b));

        return $options;
    }

    public static function isSupported(?string $region): bool
    {
        return is_string($region) && in_array($region, PhoneNumberUtil::getInstance()->getSupportedRegions(), true);
    }

    /**
     * "Türkiye (+90)"; intl adı yoksa bölge kodu.
     */
    public static function label(string $region): string
    {
        $name = Locale::getDisplayRegion('und-'.$region, 'tr');
        $name = ! is_string($name) || $name === '' ? $region : $name;
        $code = PhoneNumberUtil::getInstance()->getCountryCodeForRegion($region);

        return $code > 0 ? $name.' (+'.$code.')' : $name;
    }
}
