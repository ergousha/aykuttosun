<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Gönderim emrinin (message_sends) durumu: zamanlanmış emir anı gelince kuyruğa verilir veya iptal edilir.
 */
enum SendStatus: string implements HasColor, HasLabel
{
    case Scheduled = 'scheduled';
    case Dispatched = 'dispatched';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => 'Zamanlandı',
            self::Dispatched => 'Kuyruğa verildi',
            self::Cancelled => 'İptal edildi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scheduled => 'warning',
            self::Dispatched => 'success',
            self::Cancelled => 'gray',
        };
    }
}
