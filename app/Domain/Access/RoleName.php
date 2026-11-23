<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Filament\Support\Contracts\HasLabel;

/**
 * Panel rolleri (docs/uygulama-plani.md §4.9). Değerler roles.name kolonundadır.
 * Admin her şeyi yapar; Editör kullanıcı, ayar, menü, yedek, iletişim kanalı ve logolar dışında her şeyi.
 */
enum RoleName: string implements HasLabel
{
    case Editor = 'editor';
    case Admin = 'admin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Editor => 'Editör',
            self::Admin => 'Yönetici',
        };
    }
}
