<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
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
        private AuthFactory $auth,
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

    /**
     * Bir site üyesinin açık oturumlarını kapatır (#64): parola değiştiğinde, hesap pasifleştirildiğinde,
     * engellendiğinde veya anonimleştirildiğinde. "Beni hatırla" belirteci yenilenir; veritabanı sürücüsünde
     * ilgili üye oturum satırları silinir. Ek olarak AuthenticateMember ara katmanı oturumdaki parola özetini
     * ve hesap durumunu her istekte doğrular.
     */
    public function terminateMember(Member $member, ?string $exceptSessionId = null): int
    {
        if (! $member->wasChanged('remember_token')) {
            $member->newQuery()->whereKey($member->getKey())->update(['remember_token' => Str::random(60)]);
        }

        if ($this->config->get('session.driver') !== 'database') {
            return 0;
        }

        $guard = $this->auth->guard('member');

        if (! $guard instanceof SessionGuard) {
            return 0;
        }

        $needle = '"'.$guard->getName().'";i:'.$member->getKey().';';
        $connection = $this->config->get('session.connection');
        $table = $this->config->get('session.table');
        $db = $this->db->connection(is_string($connection) ? $connection : null);
        $tableName = is_string($table) ? $table : 'sessions';

        $idsToDelete = [];

        $db->table($tableName)
            ->select(['id', 'payload'])
            ->whereNull('user_id')
            ->orderBy('id')
            ->chunk(200, static function ($rows) use ($needle, $exceptSessionId, &$idsToDelete): void {
                foreach ($rows as $row) {
                    $id = is_string($row->id ?? null) ? $row->id : '';

                    if ($id === '' || ($exceptSessionId !== null && $id === $exceptSessionId)) {
                        continue;
                    }

                    $decoded = base64_decode(is_string($row->payload ?? null) ? $row->payload : '', true);

                    if (is_string($decoded) && str_contains($decoded, $needle)) {
                        $idsToDelete[] = $id;
                    }
                }
            });

        if ($idsToDelete === []) {
            return 0;
        }

        return $db->table($tableName)->whereIn('id', $idsToDelete)->delete();
    }
}
