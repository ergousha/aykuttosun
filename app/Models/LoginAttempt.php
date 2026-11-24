<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Hatalı giriş sayacı (TG-SEC-02). "key", e-posta veya IP'nin APP_KEY ile HMAC özetidir. Yazmak için
 * App\Support\Auth\LoginThrottle kullanılır.
 *
 * @property int $id
 * @property string $scope account|ip
 * @property string $key
 * @property int $failures
 * @property Carbon|null $locked_until
 * @property Carbon|null $last_failed_at
 */
class LoginAttempt extends Model
{
    public const string SCOPE_ACCOUNT = 'account';

    public const string SCOPE_IP = 'ip';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'failures' => 'integer',
            'locked_until' => 'datetime',
            'last_failed_at' => 'datetime',
        ];
    }
}
