<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Denetim kaydı işlemleri (TG-SEC-06). Değerler audit_logs.action kolonundadır.
 */
enum AuditAction: string implements HasColor, HasLabel
{
    case Create = 'create';
    case Update = 'update';
    case StatusChange = 'status_change';
    case Delete = 'delete';
    case Restore = 'restore';
    case ForceDelete = 'force_delete';
    case Login = 'login';
    case Logout = 'logout';
    case LoginFailed = 'login_failed';
    case UserRoleChange = 'user_role_change';
    case Download = 'download';

    public function getLabel(): string
    {
        return match ($this) {
            self::Create => 'Ekleme',
            self::Update => 'Düzenleme',
            self::StatusChange => 'Yayın durumu değişikliği',
            self::Delete => 'Silme (çöp kutusuna)',
            self::Restore => 'Geri yükleme',
            self::ForceDelete => 'Kalıcı silme',
            self::Login => 'Giriş',
            self::Logout => 'Çıkış',
            self::LoginFailed => 'Başarısız giriş',
            self::UserRoleChange => 'Kullanıcı yetkisi değişikliği',
            self::Download => 'İndirme',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Create, self::Login => 'success',
            self::Update, self::Logout => 'gray',
            self::StatusChange, self::UserRoleChange, self::Download => 'info',
            self::Restore => 'warning',
            self::Delete, self::ForceDelete, self::LoginFailed => 'danger',
        };
    }
}
