<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Katılım talebi formunun neden kapalı olduğu (İG §4.7.2: "Kontenjan dolmuş veya son başvuru saati geçmişse form
 * kapanmalı ve uygun bilgilendirme gösterilmelidir"). İletiler ziyaretçiye gösterilir.
 */
enum RegistrationClosure: string
{
    case NotRequired = 'not_required';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NotYetOpen = 'not_yet_open';
    case DeadlinePassed = 'deadline_passed';
    case Full = 'full';

    public function message(): string
    {
        return match ($this) {
            self::NotRequired => 'Bu etkinlik için katılım talebi gerekmez.',
            self::Cancelled => 'Bu etkinlik iptal edilmiştir.',
            self::Completed => 'Bu etkinlik tamamlanmıştır.',
            self::NotYetOpen => 'Başvurular henüz açılmadı.',
            self::DeadlinePassed => 'Son başvuru tarihi geçmiştir.',
            self::Full => 'Kontenjan dolmuştur.',
        };
    }
}
