<?php

declare(strict_types=1);

namespace App\Domain\Security;

use InvalidArgumentException;

/**
 * Hatalı giriş için kademeli bekleme takvimi (TG-SEC-02): her "threshold" hatalı denemede bir sonraki
 * bekleme uygulanır. Varsayılan: 5 → 1 dk, 10 → 5 dk, 15 → 15 dk, 20 ve sonrası her 5 denemede → 60 dk.
 * Saf PHP; sayaçların saklanması App\Support\Auth\LoginThrottle'dadır.
 */
final readonly class LockoutSchedule
{
    /**
     * @param  list<int>  $lockoutMinutes  kademeler; son kademe sonraki her eşikte tekrar edilir
     */
    public function __construct(
        private int $threshold = 5,
        private array $lockoutMinutes = [1, 5, 15, 60],
    ) {
        if ($threshold < 1 || $lockoutMinutes === []) {
            throw new InvalidArgumentException('Eşik en az 1 olmalı ve en az bir bekleme süresi verilmelidir.');
        }
    }

    /**
     * Toplam $failures hatalı denemeye ulaşıldığında başlayan bekleme (dakika); bu deneme beklemeyi
     * başlatmıyorsa null.
     */
    public function lockoutMinutesAfter(int $failures): ?int
    {
        if ($failures < $this->threshold || $failures % $this->threshold !== 0) {
            return null;
        }

        $stage = intdiv($failures, $this->threshold);

        return $this->lockoutMinutes[min($stage, count($this->lockoutMinutes)) - 1];
    }

    /**
     * Kalan bekleme süresi (saniye) için kullanıcıya gösterilecek dakika; en az 1.
     */
    public static function remainingMinutes(int $seconds): int
    {
        return max(1, (int) ceil($seconds / 60));
    }
}
