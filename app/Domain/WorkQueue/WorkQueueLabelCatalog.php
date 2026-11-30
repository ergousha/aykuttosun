<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

/**
 * GitHub etiket adlarının Türkçe karşılıkları ve WCAG AA uyumlu renk hesapları.
 * Eşlemede bulunmayan yeni etiketler özgün GitHub adıyla gösterilir.
 */
final class WorkQueueLabelCatalog
{
    public const string DEFAULT_COLOR = '6b7280';

    public const string DARK_TEXT = '#111827';

    public const string LIGHT_TEXT = '#ffffff';

    private const float DARK_TEXT_LUMINANCE = 0.0091;

    /** @var array<string, string> */
    public const array TRANSLATIONS = [
        'accessibility' => 'Erişilebilirlik',
        'bug' => 'Hata',
        'dast' => 'Güvenlik Taraması',
        'dependencies' => 'Bağımlılıklar',
        'docker' => 'Docker',
        'docker_compose' => 'Docker Compose',
        'documentation' => 'Dokümantasyon',
        'duplicate' => 'Yinelenen',
        'enhancement' => 'Geliştirme',
        'good first issue' => 'İyi İlk Görev',
        'help wanted' => 'Yardım Gerekli',
        'invalid' => 'Geçersiz',
        'javascript' => 'JavaScript',
        'question' => 'Soru',
        'wontfix' => 'Yapılmayacak',
    ];

    public static function translate(string $name): string
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            return '';
        }

        $key = mb_strtolower($trimmed, 'UTF-8');

        return self::TRANSLATIONS[$key] ?? $trimmed;
    }

    public static function normalizeColor(?string $hex): string
    {
        $clean = ltrim(trim((string) $hex), '#');

        if (preg_match('/^[0-9a-fA-F]{6}$/', $clean) !== 1) {
            return self::DEFAULT_COLOR;
        }

        return strtolower($clean);
    }

    public static function contrastTextHex(string $hex): string
    {
        $luminance = self::relativeLuminance(self::normalizeColor($hex));
        $contrastWithWhite = (1.0 + 0.05) / ($luminance + 0.05);
        $contrastWithDark = ($luminance + 0.05) / (self::DARK_TEXT_LUMINANCE + 0.05);

        return $contrastWithDark >= $contrastWithWhite ? self::DARK_TEXT : self::LIGHT_TEXT;
    }

    public static function borderColorCss(string $hex): string
    {
        $luminance = self::relativeLuminance(self::normalizeColor($hex));

        return $luminance > 0.75 ? 'rgba(17, 24, 39, 0.24)' : 'rgba(0, 0, 0, 0.14)';
    }

    public static function relativeLuminance(string $hex): float
    {
        $normalized = self::normalizeColor($hex);
        $r = self::linearizeChannel((int) hexdec(substr($normalized, 0, 2)));
        $g = self::linearizeChannel((int) hexdec(substr($normalized, 2, 2)));
        $b = self::linearizeChannel((int) hexdec(substr($normalized, 4, 2)));

        return (0.2126 * $r) + (0.7152 * $g) + (0.0722 * $b);
    }

    private static function linearizeChannel(int $channel): float
    {
        $srgb = $channel / 255.0;

        return $srgb <= 0.03928
            ? $srgb / 12.92
            : (($srgb + 0.055) / 1.055) ** 2.4;
    }
}
