<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * LoginThrottle::reserve() sonucu: parola denetlenmeden önce sayılmış bir giriş denemesi (TG-SEC-02).
 *
 * - $lockedFor > 0: hesap veya IP zaten beklemede; deneme reddedilir, sayılmaz, parola denetlenmez.
 * - Aksi halde deneme hesap ve IP sayacına işlenmiştir. Parola yanlışsa olduğu gibi kalır ($lockoutSeconds > 0
 *   ise bu deneme beklemeyi başlatmıştır); parola doğruysa veya deneme parola denetimine ulaşmadıysa
 *   LoginThrottle::release() ile geri alınır.
 */
final readonly class LoginReservation
{
    /**
     * @param  array<string, array{scope: string, locked_until: string|null}>  $counted  sayılan satırlar (key → bu
     *                                                                                   denemenin koyduğu bekleme bitişi)
     */
    public function __construct(
        public int $lockedFor,
        public int $lockoutSeconds = 0,
        public array $counted = [],
    ) {}

    public function isRejected(): bool
    {
        return $this->lockedFor > 0;
    }
}
