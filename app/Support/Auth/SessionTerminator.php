<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;

/**
 * Bir kullanıcının açık oturumlarını kapatır (TG-SEC-03, TG-SEC-04): parola değiştiğinde (sıfırlama dahil)
 * veya hesap devre dışı bırakıldığında. Oturumlar veritabanındadır (SESSION_DRIVER=database); satırı
 * silinen oturumun sahibi bir sonraki istekte oturumsuz kalır. "Beni hatırla" belirteci de yenilenir.
 *
 * İşlemi yapan kullanıcının kendi oturumu ($exceptSessionId) korunur: profilden parola değiştiren
 * kullanıcı çıkış yapmaz, diğer cihazlardaki oturumları kapanır.
 */
final readonly class SessionTerminator
{
    public function __construct(
        private DatabaseManager $db,
        private Config $config,
    ) {}

    public function terminate(User $user, ?string $exceptSessionId = null): int
    {
        // Model örneği değil sorgu güncellenir: model olayları (denetim kaydı) içinden çağrıldığında
        // örneğin değişiklik listesi bozulmasın.
        if (! $user->wasChanged('remember_token')) {
            $user->newQuery()->whereKey($user->getKey())->update(['remember_token' => Str::random(60)]);
        }

        if ($this->config->get('session.driver') !== 'database') {
            return 0;
        }

        $connection = $this->config->get('session.connection');
        $table = $this->config->get('session.table');

        $query = $this->db->connection(is_string($connection) ? $connection : null)
            ->table(is_string($table) ? $table : 'sessions')
            ->where('user_id', $user->getKey());

        if ($exceptSessionId !== null) {
            $query->where('id', '!=', $exceptSessionId);
        }

        return $query->delete();
    }
}
