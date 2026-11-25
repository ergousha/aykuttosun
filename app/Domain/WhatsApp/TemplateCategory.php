<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Filament\Support\Contracts\HasLabel;

/**
 * Meta şablon kategorisi (WhatsApp Business Manager'da şablon onaylanırken seçilen değer). Etkinlik bildirimleri
 * "Hizmet" (UTILITY) kategorisindedir; ücret kategoriye göre değişir (TG §12 açık konu: mesaj ücreti).
 */
enum TemplateCategory: string implements HasLabel
{
    case Utility = 'UTILITY';
    case Marketing = 'MARKETING';
    case Authentication = 'AUTHENTICATION';

    public function getLabel(): string
    {
        return match ($this) {
            self::Utility => 'Hizmet (UTILITY)',
            self::Marketing => 'Pazarlama (MARKETING)',
            self::Authentication => 'Kimlik doğrulama (AUTHENTICATION)',
        };
    }
}
