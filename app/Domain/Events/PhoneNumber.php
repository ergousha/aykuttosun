<?php

declare(strict_types=1);

namespace App\Domain\Events;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber as LibPhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * Telefon numarası değer nesnesi (TG-APP-15, TG-DB-07; libphonenumber). Girdi ülke kodsuz yazılırsa Türkiye
 * varsayılır ("0555 000 00 01", "555 000 00 01", "+90 555 000 00 01", "0090…" aynı numaradır). Saklama biçimi E.164
 * ("+905550000001"); aynı kişinin farklı yazımları aynı değere iner, böylece (event_id, phone_e164) benzersizliği
 * mükerrer başvuruyu veritabanında yakalar.
 *
 * Harf içeren girdi reddedilir (libphonenumber "abc"yi tuş takımı harfi olarak rakama çevirir). Günlüğe veya
 * ekrana tam numara yerine masked() yazılır (TG-SEC-13); __toString bilinçli olarak yoktur.
 *
 *   PhoneNumber::parseMobile($girdi)->e164()   // başvuru formu: WhatsApp kullanılan cep telefonu
 *   PhoneNumber::parse($girdi)->e164()         // engelleme listesi: herhangi bir geçerli numara
 */
final readonly class PhoneNumber
{
    public const string DEFAULT_REGION = 'TR';

    /** Ayrıştırılmaya çalışılan en uzun girdi (ayraçlarla). */
    public const int MAX_INPUT_LENGTH = 32;

    /** Testlerde kullanılabilen tek aralık: +90 555 000 00 0X (TG-TST-06). */
    public const string TEST_NUMBER_PATTERN = '/^\+90555000000\d$/';

    private function __construct(
        private string $e164,
        private string $regionCode,
        private int $countryCode,
        private PhoneNumberType $type,
    ) {}

    /**
     * Geçerli herhangi bir numara (sabit hat dahil).
     *
     * @throws InvalidPhoneNumber
     */
    public static function parse(string $input, string $defaultRegion = self::DEFAULT_REGION): self
    {
        return self::create($input, $defaultRegion) ?? throw InvalidPhoneNumber::forAny();
    }

    /**
     * Geçerli bir cep telefonu (WhatsApp için). Başarısızlıkta ileti her zaman "Lütfen geçerli bir cep telefonu
     * numarası girin." (TG §9.2).
     *
     * @throws InvalidPhoneNumber
     */
    public static function parseMobile(string $input, string $defaultRegion = self::DEFAULT_REGION): self
    {
        $number = self::create($input, $defaultRegion);

        if (! $number instanceof PhoneNumber || ! $number->isMobile()) {
            throw InvalidPhoneNumber::forMobile();
        }

        return $number;
    }

    public static function tryParse(?string $input, string $defaultRegion = self::DEFAULT_REGION): ?self
    {
        return $input === null ? null : self::create($input, $defaultRegion);
    }

    public static function isValid(?string $input, bool $mobile = false): bool
    {
        $number = self::tryParse($input);

        return $number instanceof PhoneNumber && (! $mobile || $number->isMobile());
    }

    public function e164(): string
    {
        return $this->e164;
    }

    /**
     * WhatsApp Cloud API alıcı kimliği biçimi: E.164'ün başındaki "+" olmadan rakamlar.
     */
    public function digits(): string
    {
        return substr($this->e164, 1);
    }

    public function regionCode(): string
    {
        return $this->regionCode;
    }

    public function countryCode(): int
    {
        return $this->countryCode;
    }

    /**
     * Cep telefonu mu? Bazı ülkelerde (ör. ABD) sabit hat ile cep ayırt edilemez; o numaralar da kabul edilir.
     */
    public function isMobile(): bool
    {
        return in_array($this->type, [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE], true);
    }

    /**
     * Panelde okunur biçim: "+90 555 000 00 01".
     */
    public function international(): string
    {
        return self::util()->format($this->lib(), PhoneNumberFormat::INTERNATIONAL);
    }

    /**
     * Ülke içi biçim: "0555 000 00 01".
     */
    public function national(): string
    {
        return self::util()->format($this->lib(), PhoneNumberFormat::NATIONAL);
    }

    /**
     * Günlük ve bildirimler için maskeli biçim: "+90********01" (TG-SEC-13).
     */
    public function masked(): string
    {
        return PhoneMasker::mask($this->e164);
    }

    public function equals(self $other): bool
    {
        return $this->e164 === $other->e164;
    }

    /**
     * +90 555 000 00 0X aralığında mı (TG-TST-06)? Hazırlık ortamı ve testler yalnızca bu numaralara gönderir.
     */
    public function isTestNumber(): bool
    {
        return preg_match(self::TEST_NUMBER_PATTERN, $this->e164) === 1;
    }

    private static function create(string $input, string $defaultRegion): ?self
    {
        $input = trim($input);

        if ($input === '' || mb_strlen($input) > self::MAX_INPUT_LENGTH || preg_match('/^[0-9+().\-\s]+$/u', $input) !== 1) {
            return null;
        }

        if (substr_count($input, '+') > 1 || (str_contains($input, '+') && ! str_starts_with($input, '+'))) {
            return null;
        }

        $util = self::util();

        try {
            $number = $util->parse($input, $defaultRegion);
        } catch (NumberParseException) {
            return null;
        }

        if (! $util->isValidNumber($number)) {
            return null;
        }

        return new self(
            $util->format($number, PhoneNumberFormat::E164),
            (string) $util->getRegionCodeForNumber($number),
            (int) $number->getCountryCode(),
            $util->getNumberType($number),
        );
    }

    private function lib(): LibPhoneNumber
    {
        return self::util()->parse($this->e164);
    }

    private static function util(): PhoneNumberUtil
    {
        return PhoneNumberUtil::getInstance();
    }
}
