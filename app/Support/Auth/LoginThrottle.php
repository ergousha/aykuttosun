<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Domain\Security\LockoutSchedule;
use App\Models\LoginAttempt;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Lottery;

/**
 * Hatalı giriş koruması (TG-SEC-02, docs/uygulama-plani.md §4.8): hesap (girilen e-posta) ve IP başına
 * login_attempts tablosunda kademeli bekleme. Bekleme süresince doğru parola da reddedilir. Var olmayan
 * hesaplar da aynı şekilde sayılır; böylece yanıt hesabın varlığını belli etmez.
 *
 * Sayaç son hatalı denemeden "reset_after" saniye sonra sıfırlanır; başarılı giriş hesap sayacını siler
 * (IP sayacı kalır). Bekleme sırasında yapılan denemeler sayılmaz.
 */
final readonly class LoginThrottle
{
    public function __construct(
        private ConnectionInterface $db,
        private LockoutSchedule $schedule,
        private string $hashKey,
        private int $resetAfterSeconds,
    ) {}

    /**
     * Kalan bekleme süresi (saniye); bekleme yoksa 0. Hesap ve IP beklemelerinin uzunu döner.
     */
    public function lockedFor(string $email, ?string $ip): int
    {
        $now = Carbon::now();

        $lockedUntil = LoginAttempt::query()
            ->whereIn('key', [$this->key(LoginAttempt::SCOPE_ACCOUNT, $email), $this->key(LoginAttempt::SCOPE_IP, $ip)])
            ->where('locked_until', '>', $now)
            ->max('locked_until');

        if ($lockedUntil === null) {
            return 0;
        }

        return max(1, (int) ceil($now->diffInSeconds(Carbon::parse((string) $lockedUntil), absolute: true)));
    }

    /**
     * Hatalı denemeyi hesap ve IP sayacına işler. Bu deneme bir bekleme başlattıysa süresi (saniye), yoksa 0.
     */
    public function recordFailure(string $email, ?string $ip): int
    {
        $seconds = max(
            $this->hit(LoginAttempt::SCOPE_ACCOUNT, $this->key(LoginAttempt::SCOPE_ACCOUNT, $email)),
            $this->hit(LoginAttempt::SCOPE_IP, $this->key(LoginAttempt::SCOPE_IP, $ip)),
        );

        Lottery::odds(1, 50)->winner(fn (): int => $this->prune())->choose();

        return $seconds;
    }

    /**
     * Başarılı girişten sonra hesap sayacını siler.
     */
    public function clear(string $email): void
    {
        LoginAttempt::query()
            ->where('scope', LoginAttempt::SCOPE_ACCOUNT)
            ->where('key', $this->key(LoginAttempt::SCOPE_ACCOUNT, $email))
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

    private function hit(string $scope, string $key, bool $retry = true): int
    {
        try {
            return $this->db->transaction(function () use ($scope, $key): int {
                $now = Carbon::now();

                $attempt = LoginAttempt::query()->where('scope', $scope)->where('key', $key)->lockForUpdate()->first()
                    ?? (new LoginAttempt)->forceFill(['scope' => $scope, 'key' => $key, 'failures' => 0]);

                $isLocked = $attempt->locked_until?->isAfter($now) ?? false;

                if ($isLocked) {
                    return 0;
                }

                if ($attempt->last_failed_at?->lt($now->copy()->subSeconds($this->resetAfterSeconds)) ?? false) {
                    $attempt->failures = 0;
                }

                $attempt->failures++;
                $attempt->last_failed_at = $now;
                $minutes = $this->schedule->lockoutMinutesAfter($attempt->failures);
                $attempt->locked_until = $minutes === null ? null : $now->copy()->addMinutes($minutes);
                $attempt->save();

                return $minutes === null ? 0 : $minutes * 60;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Aynı anda iki ilk deneme: satırı diğeri oluşturdu, bir kez daha denenir.
            if (! $retry) {
                throw $exception;
            }

            return $this->hit($scope, $key, retry: false);
        }
    }

    private function key(string $scope, ?string $value): string
    {
        $normalized = $scope === LoginAttempt::SCOPE_ACCOUNT
            ? mb_strtolower(trim((string) $value))
            : ($value ?? 'bilinmiyor');

        return hash_hmac('sha256', $scope.'|'.$normalized, $this->hashKey);
    }
}
