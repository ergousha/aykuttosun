<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Mecranın katılım talebi kuralı (İG §4.7.1).
 */
enum RegistrationRule: string
{
    /** Herkese açık yayın: kayıt istenmez, izleme bağlantısı doğrudan gösterilir (YouTube). */
    case Never = 'never';

    /** Kayıtlı katılım: bağlantı gizlidir, "Katılım Talebi Oluştur" (Zoom). */
    case Always = 'always';

    /** Editör etkinlikte seçer (yüz yüze, diğer). */
    case Optional = 'optional';

    /**
     * Editörün seçimine bu kural uygulanınca kaydedilecek değer.
     */
    public function resolve(bool $requested): bool
    {
        return match ($this) {
            self::Never => false,
            self::Always => true,
            self::Optional => $requested,
        };
    }
}
