<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Domain\Security\LockoutSchedule;
use App\Models\LoginAttempt;
use App\Models\Member;
use App\Models\User;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Lottery;
use Normalizer;

/**
 * Hatalı giriş koruması (TG-SEC-02, docs/uygulama-plani.md §4.8): hesap ve IP başına login_attempts tablosunda
 * kademeli bekleme. Bekleme süresince doğru parola da reddedilir. Var olmayan hesaplar da aynı şekilde sayılır;
 * böylece yanıt hesabın varlığını belli etmez.
 *
 * Hesap sayacı girilen metne değil, çözümlenen kimliğe bağlıdır (K-BD-01): adres bir kullanıcıya eşleşiyorsa
 * (users.email karşılaştırması veritabanı harmanlamasıyla, aksan ve büyük/küçük harf duyarsız) anahtar
 * kullanıcı kimliğidir; "édítor@…" ile "editor@…" aynı sayacı paylaşır. Eşleşmeyen adresler küçük harfe
 * çevrilip aksanları atılarak anahtarlanır.
 *
 * Giriş sayfası denemeyi parola denetlenmeden ÖNCE atomik olarak sayar (reserve), parola doğruysa geri alır
 * (release). Böylece eşzamanlı istekler beklemeyi aşamaz (K-BD-02). Satırlar önce INSERT IGNORE ile
 * oluşturulur, sonra sabit sırayla FOR UPDATE kilitlenir; kilitlenme (deadlock) olursa işlem yeniden denenir.
 *
 * Sayaç son hatalı denemeden "reset_after" saniye sonra sıfırlanır; başarılı giriş hesap sayacını siler
 * (IP sayacı kalır). Bekleme sırasında yapılan denemeler sayılmaz.
 */
final readonly class LoginThrottle
{
    public const string REALM_USER = 'user';

    public const string REALM_MEMBER = 'member';

    /** Kilitlenme veya serileştirme hatasında işlemin en fazla deneme sayısı. */
    private const int TRANSACTION_ATTEMPTS = 5;

    public function __construct(
        private ConnectionInterface $db,
        private LockoutSchedule $schedule,
        private string $hashKey,
        private int $resetAfterSeconds,
    ) {}

    /**
     * Kalan bekleme süresi (saniye); bekleme yoksa 0. Hesap ve IP beklemelerinin uzunu döner.
     */
    public function lockedFor(string $email, ?string $ip, string $realm = self::REALM_USER): int
    {
        $now = Carbon::now();

        $lockedUntil = LoginAttempt::query()
            ->whereIn('key', [$this->accountKey($email, $realm), $this->ipKey($ip)])
            ->where('locked_until', '>', $now)
            ->max('locked_until');

        return $lockedUntil === null ? 0 : $this->secondsUntil($now, Carbon::parse((string) $lockedUntil));
    }

    /**
     * Parola denetiminden önce denemeyi hesap ve IP sayacına atomik olarak işler. Hesap veya IP beklemedeyse
     * hiçbir şey sayılmaz ve kalan süre döner (LoginReservation::isRejected()).
     */
    public function reserve(string $email, ?string $ip, string $realm = self::REALM_USER): LoginReservation
    {
        $keys = $this->keys($email, $ip, $realm);

        return $this->locked($keys, function (array $rows, Carbon $now): LoginReservation {
            $lockedFor = 0;

            foreach ($rows as $attempt) {
                if ($attempt->locked_until?->isAfter($now) ?? false) {
                    $lockedFor = max($lockedFor, $this->secondsUntil($now, $attempt->locked_until));
                }
            }

            if ($lockedFor > 0) {
                return new LoginReservation($lockedFor);
            }

            $lockoutSeconds = 0;
            $counted = [];

            foreach ($rows as $key => $attempt) {
                $lockoutSeconds = max($lockoutSeconds, $this->countFailure($attempt, $now));
                $counted[$key] = ['scope' => $attempt->scope, 'locked_until' => $attempt->locked_until?->toDateTimeString()];
            }

            return new LoginReservation(0, $lockoutSeconds, $counted);
        });
    }

    /**
     * Parola doğru çıktı veya deneme parola denetimine ulaşmadı: reserve() ile sayılanı geri alır. Bu deneme
     * bir bekleme başlattıysa o bekleme de kalkar.
     */
    public function release(LoginReservation $reservation): void
    {
        if ($reservation->counted === []) {
            return;
        }

        $keys = array_map(fn (array $row): string => $row['scope'], $reservation->counted);

        $this->locked($keys, function (array $rows) use ($reservation): null {
            foreach ($rows as $key => $attempt) {
                if (! $attempt->exists || $attempt->failures < 1) {
                    continue;
                }

                $attempt->failures--;

                $setByThis = $reservation->counted[$key]['locked_until'];

                if ($setByThis !== null && $attempt->locked_until?->toDateTimeString() === $setByThis) {
                    $attempt->locked_until = null;
                }

                $attempt->save();
            }

            return null;
        }, create: false);
    }

    /**
     * Hatalı denemeyi hesap ve IP sayacına işler (reserve() kullanılmayan yollar: çok adımlı doğrulamadan sonraki
     * yeniden denetim). Beklemedeki sayaç artmaz. Bu deneme bir bekleme başlattıysa süresi (saniye), yoksa 0.
     */
    public function recordFailure(string $email, ?string $ip, string $realm = self::REALM_USER): int
    {
        $seconds = $this->locked($this->keys($email, $ip, $realm), function (array $rows, Carbon $now): int {
            $seconds = 0;

            foreach ($rows as $attempt) {
                if (! ($attempt->locked_until?->isAfter($now) ?? false)) {
                    $seconds = max($seconds, $this->countFailure($attempt, $now));
                }
            }

            return $seconds;
        });

        Lottery::odds(1, 50)->winner(fn (): int => $this->prune())->choose();

        return $seconds;
    }

    /**
     * Başarılı girişten sonra kullanıcının veya site üyesinin hesap sayacını siler.
     */
    public function clear(User|Member $authenticatable): void
    {
        $prefix = $authenticatable instanceof Member ? 'member:' : 'user:';

        LoginAttempt::query()
            ->where('scope', LoginAttempt::SCOPE_ACCOUNT)
            ->where('key', $this->hash(LoginAttempt::SCOPE_ACCOUNT, $prefix.$authenticatable->getKey()))
            ->delete();
    }

    /**
     * Süresi geçmiş ve sıfırlanma süresini doldurmuş sayaçları siler.
     */
    public function prune(): int
    {
        $now = Carbon::now();

        return LoginAttempt::query()
            ->where('last_failed_at', '<', $now->copy()->subSeconds($this->resetAfterSeconds))
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', $now))
            ->delete();
    }

    /**
     * Hesap sayacının dayandığı kimlik: eşleşen kayıt varsa "user:<id>" / "member:<id>", yoksa sadeleştirilmiş adres.
     */
    public function accountIdentity(string $email, string $realm = self::REALM_USER): string
    {
        $email = trim($email);
        $isMember = $realm === self::REALM_MEMBER;

        if ($email !== '') {
            $id = $isMember
                ? Member::query()->where('email', mb_strtolower($email))->value('id')
                : User::query()->where('email', $email)->value('id');

            if ($id !== null) {
                return ($isMember ? 'member:' : 'user:').(is_scalar($id) ? (string) $id : '');
            }
        }

        $normalized = class_exists(Normalizer::class) ? Normalizer::normalize($email, Normalizer::FORM_KD) : $email;
        $stripped = preg_replace('/\p{Mn}+/u', '', is_string($normalized) ? $normalized : $email);
        $prefix = $isMember ? 'member-email:' : 'email:';

        return $prefix.mb_strtolower(is_string($stripped) ? $stripped : $email);
    }

    /**
     * Bir hatalı denemeyi satıra işler; bu deneme bir bekleme başlattıysa süresi (saniye).
     */
    private function countFailure(LoginAttempt $attempt, Carbon $now): int
    {
        if ($attempt->last_failed_at?->lt($now->copy()->subSeconds($this->resetAfterSeconds)) ?? false) {
            $attempt->failures = 0;
        }

        $attempt->failures++;
        $attempt->last_failed_at = $now;
        $minutes = $this->schedule->lockoutMinutesAfter($attempt->failures);
        $attempt->locked_until = $minutes === null ? null : $now->copy()->addMinutes($minutes);
        $attempt->save();

        return $minutes === null ? 0 : $minutes * 60;
    }

    /**
     * Satırları (yoksa oluşturup) anahtar sırasıyla kilitler ve $callback'i aynı işlemde çalıştırır. Sabit sıra,
     * aynı hesap veya IP için eşzamanlı isteklerin birbirini kilitlemesini önler; yine de kilitlenme olursa
     * işlem yeniden denenir.
     *
     * @template TResult
     *
     * @param  array<string, string>  $keys  key → scope
     * @param  Closure(array<string, LoginAttempt>, Carbon): TResult  $callback
     * @return TResult
     */
    private function locked(array $keys, Closure $callback, bool $create = true): mixed
    {
        ksort($keys);

        if ($create) {
            $this->createMissing($keys);
        }

        return $this->db->transaction(function () use ($keys, $callback): mixed {
            $now = Carbon::now();
            $rows = [];

            foreach ($keys as $key => $scope) {
                $rows[$key] = LoginAttempt::query()->where('scope', $scope)->where('key', $key)->lockForUpdate()->first()
                    // Satır arada temizlendiyse (prune) işlem içinde yeniden oluşturulur.
                    ?? (new LoginAttempt)->forceFill(['scope' => $scope, 'key' => $key, 'failures' => 0]);
            }

            return $callback($rows, $now);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Eksik satırları kilit almadan önce, ayrı ve kısa bir ifadeyle oluşturur. Var olmayan satırı FOR UPDATE ile
     * okuyup ardından eklemek eşzamanlı ilk denemelerde kilitlenmeye yol açıyordu.
     *
     * @param  array<string, string>  $keys
     */
    private function createMissing(array $keys): void
    {
        $now = Carbon::now();
        $rows = [];

        foreach ($keys as $key => $scope) {
            $rows[] = ['scope' => $scope, 'key' => $key, 'failures' => 0, 'created_at' => $now, 'updated_at' => $now];
        }

        try {
            $this->db->transaction(fn (): int => LoginAttempt::query()->insertOrIgnore($rows), self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            // INSERT IGNORE yinelenen satırı atlar; bu yol yalnızca savunma amaçlıdır.
        }
    }

    /**
     * @return array<string, string> key → scope
     */
    private function keys(string $email, ?string $ip, string $realm = self::REALM_USER): array
    {
        return [
            $this->accountKey($email, $realm) => LoginAttempt::SCOPE_ACCOUNT,
            $this->ipKey($ip) => LoginAttempt::SCOPE_IP,
        ];
    }

    private function accountKey(string $email, string $realm = self::REALM_USER): string
    {
        return $this->hash(LoginAttempt::SCOPE_ACCOUNT, $this->accountIdentity($email, $realm));
    }

    private function ipKey(?string $ip): string
    {
        return $this->hash(LoginAttempt::SCOPE_IP, $ip ?? 'bilinmiyor');
    }

    private function hash(string $scope, string $value): string
    {
        return hash_hmac('sha256', $scope.'|'.$value, $this->hashKey);
    }

    private function secondsUntil(Carbon $now, Carbon $until): int
    {
        return max(1, (int) ceil($now->diffInSeconds($until, absolute: true)));
    }
}
