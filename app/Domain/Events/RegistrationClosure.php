<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Başvurunun neden kapalı olduğu (#65; kontenjan kontrolü kaldırılmıştır). İletiler üyeye gösterilir.
 */
enum RegistrationClosure: string
{
    case NotRequired = 'not_required';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NotYetOpen = 'not_yet_open';
    case DeadlinePassed = 'deadline_passed';

    public function message(): string
    {
        return match ($this) {
            self::NotRequired => 'Bu etkinlik için katılım talebi gerekmez.',
            self::Cancelled => 'Bu etkinlik iptal edilmiştir.',
            self::Completed => 'Bu etkinlik tamamlanmıştır.',
            self::NotYetOpen => 'Başvurular henüz açılmadı.',
            self::DeadlinePassed => 'Son başvuru tarihi geçmiştir.',
        };
    }
}
