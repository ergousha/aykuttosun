<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;

/**
 * Eski data.js "iletisim" nesnesi → iletişim kanalları (B3 contact_channels; K-B3-03). İletişim sayfasının iki sütunu
 * ve sayfa altı eski sitedekiyle aynı sırada ve aynı görünen metinle kurulur (SiteShellSeeder'ın elle yazdığı
 * satırlarla birebir; aktarım tohumun kurduğu kanalları kendi kaydı sayar):
 *
 *   tel + telHref, whatsapp, mail          Tefekkür Denizi İrfan Okulu: Telefon, WhatsApp, E-posta
 *   okul.instagram/facebook/tiktok         okul sütunu (Instagram sayfa altında)
 *   aykut.youtube/instagram/facebook/mail  Aykut Tosun sütunu (YouTube sayfa altında)
 *
 * Anahtar ("okul.telefon", "aykut.youtube" …) aktarım kaydının kalıcı kimliğidir.
 */
final class LegacyContactChannels
{
    /**
     * @param  array<array-key, mixed>  $contact  data.js iletisim
     * @return array<string, array{group: ContactGroup, type: ContactChannelType, label: string, handle: string, url: string, show_in_footer: bool, sort_order: int}>
     */
    public static function fromLegacy(array $contact): array
    {
        $school = is_array($contact['okul'] ?? null) ? $contact['okul'] : [];
        $author = is_array($contact['aykut'] ?? null) ? $contact['aykut'] : [];
        $phone = LegacyDataset::text($contact, 'tel');
        $phoneHref = LegacyDataset::text($contact, 'telHref');
        $schoolMail = LegacyDataset::text($contact, 'mail');
        $authorMail = LegacyDataset::text($author, 'mail');

        $rows = [
            ContactGroup::School->value => [
                'telefon' => [ContactChannelType::Phone, 'Telefon', $phone, $phoneHref !== '' ? $phoneHref : ($phone !== '' ? 'tel:'.preg_replace('/[^\d+]/', '', $phone) : ''), false],
                'whatsapp' => [ContactChannelType::WhatsApp, 'WhatsApp', 'Mesaj gönderin', LegacyDataset::text($contact, 'whatsapp'), false],
                'e-posta' => [ContactChannelType::Email, 'E-posta', $schoolMail, $schoolMail !== '' ? 'mailto:'.$schoolMail : '', false],
                'instagram' => [ContactChannelType::Instagram, 'Instagram', self::handle(LegacyDataset::text($school, 'instagram'), '@'), LegacyDataset::text($school, 'instagram'), true],
                'facebook' => [ContactChannelType::Facebook, 'Facebook', self::handle(LegacyDataset::text($school, 'facebook')), LegacyDataset::text($school, 'facebook'), false],
                'tiktok' => [ContactChannelType::TikTok, 'TikTok', self::handle(LegacyDataset::text($school, 'tiktok'), '@'), LegacyDataset::text($school, 'tiktok'), false],
            ],
            ContactGroup::Author->value => [
                'youtube' => [ContactChannelType::YouTube, 'YouTube', self::handle(LegacyDataset::text($author, 'youtube'), '@'), LegacyDataset::text($author, 'youtube'), true],
                'instagram' => [ContactChannelType::Instagram, 'Instagram', self::handle(LegacyDataset::text($author, 'instagram'), '@'), LegacyDataset::text($author, 'instagram'), false],
                'facebook' => [ContactChannelType::Facebook, 'Facebook', self::handle(LegacyDataset::text($author, 'facebook')), LegacyDataset::text($author, 'facebook'), false],
                'e-posta' => [ContactChannelType::Email, 'E-posta', $authorMail, $authorMail !== '' ? 'mailto:'.$authorMail : '', false],
            ],
        ];

        $channels = [];

        foreach ($rows as $group => $groupRows) {
            $position = 0;

            foreach ($groupRows as $name => [$type, $label, $handle, $url, $footer]) {
                if ($url === '') {
                    continue;
                }

                $channels[$group.'.'.$name] = [
                    'group' => ContactGroup::from($group),
                    'type' => $type,
                    'label' => $label,
                    'handle' => $handle,
                    'url' => $url,
                    'show_in_footer' => $footer,
                    'sort_order' => ++$position,
                ];
            }
        }

        return $channels;
    }

    /**
     * Profil adresinin son yol parçası: "https://www.instagram.com/ad/" → "@ad"; "…/@ad" → "@ad".
     */
    private static function handle(string $url, string $prefix = ''): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $segment = $path === '' ? '' : (string) array_last(explode('/', $path));

        if ($segment === '') {
            return '';
        }

        return str_starts_with($segment, '@') || $prefix === '' ? $segment : $prefix.$segment;
    }
}
