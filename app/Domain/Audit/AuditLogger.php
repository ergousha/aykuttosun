<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Models\AuditLog;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * audit_logs tablosuna yalnızca ekleme yapan kayıt servisi (TG-SEC-06, TG-DB-09).
 *
 * İçerik modelleri bunu Auditable trait'i üzerinden otomatik kullanır. Kimlik modülü (B1) giriş, çıkış ve
 * başarısız giriş için doğrudan çağırır: app(AuditLogger::class)->log(AuditAction::Login, user: $user).
 * IP adresi saklanmaz. Değişiklik özetinde yalnızca alan adları ve kısa durum/rol değerleri tutulur;
 * içerik gövdesi, parola veya gizli alan değeri asla yazılmaz.
 */
final class AuditLogger
{
    private static int $muted = 0;

    public function __construct(private readonly AuthFactory $auth) {}

    /**
     * @param  array<string, mixed>  $summary  kısa özet, ör. ['fields' => ['title'], 'status' => ['from' => 'draft', 'to' => 'published']]
     * @param  Authenticatable|null  $user  boşsa oturumdaki kullanıcı
     */
    public function log(AuditAction $action, ?Model $target = null, array $summary = [], ?Authenticatable $user = null): ?AuditLog
    {
        if (self::$muted > 0) {
            return null;
        }

        $user ??= $this->auth->guard()->user();
        $userId = $user?->getAuthIdentifier();

        $log = new AuditLog;
        $log->forceFill([
            'user_id' => is_int($userId) || is_string($userId) ? (int) $userId : null,
            'user_name' => $this->userName($user),
            'action' => $action,
            'auditable_type' => $target?->getMorphClass(),
            'auditable_id' => $target?->getKey(),
            'summary' => $summary === [] ? null : $summary,
        ]);
        $log->save();

        return $log;
    }

    /**
     * Verilen işlem süresince kayıt tutulmaz (tohumlama ve veri aktarımı için).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutLogging(Closure $callback): mixed
    {
        self::$muted++;

        try {
            return $callback();
        } finally {
            self::$muted--;
        }
    }

    public static function isMuted(): bool
    {
        return self::$muted > 0;
    }

    private function userName(?Authenticatable $user): ?string
    {
        if (! $user instanceof Model) {
            return null;
        }

        $name = $user->getAttribute('name') ?? $user->getAttribute('email');

        return is_string($name) ? mb_substr($name, 0, 255) : null;
    }
}
