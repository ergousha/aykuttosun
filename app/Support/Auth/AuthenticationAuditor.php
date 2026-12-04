<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Domain\Access\RoleName;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Carbon;

/**
 * Giriş, çıkış ve başarısız giriş denetim kaydı (TG-SEC-06) ve başarılı girişin yan etkileri: hatalı giriş
 * sayacının (hesap) silinmesi ve users.last_login_at. IP adresi ve girilen e-posta kaydedilmez (K-A2-05);
 * başarısız girişte yalnızca neden yazılır.
 */
final readonly class AuthenticationAuditor
{
    public function __construct(
        private AuditLogger $audit,
        private LoginThrottle $throttle,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, $this->handleLogin(...));
        $events->listen(Logout::class, $this->handleLogout(...));
        $events->listen(Failed::class, $this->handleFailed(...));
    }

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->throttle->clear($event->user);

        // Sorgu ile: model olayları (denetim "düzenleme" kaydı, oturum sonlandırma) tetiklenmez.
        $event->user->newQuery()->whereKey($event->user->getKey())->update(['last_login_at' => Carbon::now()]);

        $this->audit->log(AuditAction::Login, user: $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->log(AuditAction::Logout, user: $event->user);
        }
    }

    public function handleFailed(Failed $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        $user = $event->user instanceof User ? $event->user : null;

        $reason = match (true) {
            ! $user instanceof User => 'unknown_account',
            ! $user->is_active || ! $user->roleName() instanceof RoleName => 'inactive',
            default => 'invalid_credentials',
        };

        $this->audit->log(AuditAction::LoginFailed, summary: ['reason' => $reason], user: $user);
    }
}
