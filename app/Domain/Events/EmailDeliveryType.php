<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Etkinlik e-posta gönderim türü (email_deliveries.type, #65).
 */
enum EmailDeliveryType: string implements HasColor, HasIcon, HasLabel
{
    case Approval = 'approval';
    case Reminder = 'reminder';
    case ScheduleChange = 'schedule_change';
    case Cancellation = 'cancellation';
    case Announcement = 'announcement';
    case JoinReset = 'join_reset';

    public function getLabel(): string
    {
        return match ($this) {
            self::Approval => 'Başvuru Onayı',
            self::Reminder => 'Hatırlatma',
            self::ScheduleChange => 'Saat Değişikliği',
            self::Cancellation => 'Etkinlik İptali',
            self::Announcement => 'Duyuru',
            self::JoinReset => 'Giriş Hakkı Sıfırlama',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Approval => 'success',
            self::Reminder => 'info',
            self::ScheduleChange => 'warning',
            self::Cancellation => 'danger',
            self::Announcement => 'primary',
            self::JoinReset => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Approval => 'heroicon-o-check-circle',
            self::Reminder => 'heroicon-o-bell',
            self::ScheduleChange => 'heroicon-o-clock',
            self::Cancellation => 'heroicon-o-x-circle',
            self::Announcement => 'heroicon-o-megaphone',
            self::JoinReset => 'heroicon-o-arrow-path',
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
