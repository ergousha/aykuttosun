<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Katılım geçiş hakkı daha önce tüketildiğinde veya iptal edildiğinde (409 Conflict) fırlatılır (#66).
 */
final class JoinPassConflictException extends RuntimeException
{
    public static function alreadyClaimed(): self
    {
        return new self('Bu etkinlik için tek kullanımlık giriş hakkınız daha önce kullanılmıştır. Bağlantınız koptuysa yönetim ekibiyle iletişime geçerek giriş hakkınızın sıfırlanmasını isteyebilirsiniz.');
    }

    public static function revoked(): self
    {
        return new self('Bu etkinlik için oda erişiminiz iptal edilmiştir.');
    }
}
