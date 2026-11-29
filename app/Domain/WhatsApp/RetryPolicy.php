<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Yeniden deneme ve geri çekilme (TG-APP-17 "hız sınırına uyan geri çekilmeli yeniden deneme").
 *
 * - Yalnızca GraphError::isRetryable() hatalar ve deneme sayısı en çoğa ulaşmadıysa yeniden denenir.
 * - Bekleme: ayardaki dizi (varsayılan 60, 300, 900, 3600 sn) deneme sırasına göre; dizi bitince son değer.
 *   Meta Retry-After verdiyse ve daha uzunsa o kullanılır; aynı kişiye sık mesaj (131056) en az PAIR_RATE_SECONDS.
 * - İş hiçbir zaman uyumaz (sleep yok): bekleme kuyruğa geri bırakmayla yapılır; zamanlayıcının 50 saniyelik
 *   kuyruk bütçesi (K-AD-01) bekleme yüzünden tükenmez.
 */
final readonly class RetryPolicy
{
    /** Meta'nın aynı alıcıya izin verdiği en kısa aralıktan (6 sn) güvenli pay. */
    public const int PAIR_RATE_SECONDS = 60;

    /** En uzun bekleme: 1 gün. */
    public const int MAX_DELAY_SECONDS = 86_400;

    /** @var list<int> */
    public array $schedule;

    /**
     * @param  list<int>  $schedule  saniye
     */
    public function __construct(
        public int $maxAttempts,
        array $schedule,
    ) {
        $clean = array_values(array_filter($schedule, static fn (int $seconds): bool => $seconds > 0));
        $this->schedule = $clean === [] ? [60] : $clean;
    }

    /**
     * $attempts = şimdiye dek yapılan (bu hata dahil) gönderim denemesi sayısı.
     *
     * @return int|null bekleme saniyesi; yeniden denenmeyecekse null
     */
    public function delayAfter(int $attempts, GraphError $error): ?int
    {
        if (! $error->isRetryable() || $attempts >= max(1, $this->maxAttempts)) {
            return null;
        }

        $delay = $this->schedule[min(max($attempts, 1), count($this->schedule)) - 1];

        if ($error->code === 131056) {
            $delay = max($delay, self::PAIR_RATE_SECONDS);
        }

        if ($error->retryAfter !== null && $error->retryAfter > $delay) {
            $delay = $error->retryAfter;
        }

        return min($delay, self::MAX_DELAY_SECONDS);
    }
}
