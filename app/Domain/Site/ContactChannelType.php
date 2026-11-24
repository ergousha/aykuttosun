<?php

declare(strict_types=1);

namespace App\Domain\Site;

use Filament\Support\Contracts\HasLabel;

/**
 * İletişim kanalı türü: simgeyi, renk sınıfını (.ci.wa …) ve boş adres için türetilen bağlantıyı belirler.
 */
enum ContactChannelType: string implements HasLabel
{
    case Phone = 'phone';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case Telegram = 'telegram';
    case X = 'x';
    case Website = 'website';

    public function getLabel(): string
    {
        return match ($this) {
            self::Phone => 'Telefon',
            self::WhatsApp => 'WhatsApp',
            self::Email => 'E-posta',
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::Telegram => 'Telegram',
            self::X => 'X (Twitter)',
            self::Website => 'Web sitesi',
        };
    }

    public function icon(): SiteIcon
    {
        return match ($this) {
            self::Phone => SiteIcon::Phone,
            self::WhatsApp => SiteIcon::WhatsApp,
            self::Email => SiteIcon::Mail,
            self::Instagram => SiteIcon::Instagram,
            self::Facebook => SiteIcon::Facebook,
            self::TikTok => SiteIcon::TikTok,
            self::YouTube => SiteIcon::YouTube,
            self::Telegram => SiteIcon::Telegram,
            self::X => SiteIcon::X,
            self::Website => SiteIcon::External,
        };
    }

    /**
     * Eski sitenin renk sınıfı (.contact-list .ci.<sınıf>); yeni türlerin sınıfları site-extra.css'tedir.
     */
    public function cssClass(): string
    {
        return match ($this) {
            self::Phone => 'ph',
            self::WhatsApp => 'wa',
            self::Email => 'ml',
            self::Instagram => 'ig',
            self::Facebook => 'fb',
            self::TikTok => 'tt',
            self::YouTube => 'yt',
            self::Telegram => 'tg',
            self::X => 'x',
            self::Website => 'web',
        };
    }

    /**
     * Adres girilmemişse kısa metinden türetilen bağlantı (telefon → tel:, e-posta → mailto:, WhatsApp → wa.me).
     */
    public function hrefFromHandle(string $handle): ?string
    {
        $handle = trim($handle);

        if ($handle === '') {
            return null;
        }

        return match ($this) {
            self::Phone => 'tel:'.self::internationalDigits($handle, withPlus: true),
            self::WhatsApp => 'https://wa.me/'.self::internationalDigits($handle, withPlus: false),
            self::Email => 'mailto:'.$handle,
            default => null,
        };
    }

    /**
     * "0552 913 12 11" → "+905529131211". Ülke kodsuz yerel numaralar Türkiye (+90) kabul edilir.
     */
    private static function internationalDigits(string $phone, bool $withPlus): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        if (str_starts_with(trim($phone), '+') || str_starts_with($digits, '90')) {
            $international = $digits;
        } elseif (str_starts_with($digits, '0')) {
            $international = '90'.substr($digits, 1);
        } else {
            $international = '90'.$digits;
        }

        return ($withPlus ? '+' : '').$international;
    }
}
