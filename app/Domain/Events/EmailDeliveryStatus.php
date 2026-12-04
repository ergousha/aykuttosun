<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * E-posta gönderim durumu (email_deliveries.status, #65).
 */
enum EmailDeliveryStatus: string implements HasColor, HasIcon, HasLabel
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Queued => 'Bekleyen',
            self::Sent => 'Gönderildi',
            self::Failed => 'Hata',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Queued => 'warning',
            self::Sent => 'success',
            self::Failed => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Queued => 'heroicon-o-clock',
            self::Sent => 'heroicon-o-check-circle',
            self::Failed => 'heroicon-o-exclamation-triangle',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
