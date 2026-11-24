<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * Panel avatarı: adın baş harfleriyle yerelde üretilen SVG (data: adresi). Filament'in varsayılanı
 * ui-avatars.com'dan görsel ister; bu hem CSP'yi (img-src 'self' data:) hem de "üçüncü taraf istek yok"
 * ilkesini bozar (docs/kararlar.md K-B1-09).
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $initials = collect(preg_split('/\s+/u', trim(Filament::getNameForDefaultAvatar($record))) ?: [])
            ->map(static fn (string $word): string => mb_substr((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $word), 0, 1))
            ->filter()
            ->take(2)
            ->map(static fn (string $letter): string => mb_strtoupper(strtr($letter, ['i' => 'İ', 'ı' => 'I'])))
            ->join('');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="#09090b"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#ffffff" '
            .'font-family="system-ui, sans-serif" font-size="26">'.e($initials).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
