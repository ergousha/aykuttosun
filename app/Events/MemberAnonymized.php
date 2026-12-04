<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Bir site üyesi anonimleştirildiğinde (kendi isteğiyle /hesabim/sil veya Admin işlemi) yayınlanır (TG-SEC-15).
 * İleriki fazlarda (Tevhidhâne başvuruları, katılım biletleri ve e-posta günlüğü) ilgili kişisel verileri temizler.
 */
final readonly class MemberAnonymized
{
    use Dispatchable;

    public function __construct(public int $memberId) {}
}
