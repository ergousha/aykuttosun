<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Özet ekranının sayı kutuları (TG-APP-05). Her sayı 60 saniye önbellekte tutulur (CACHE_TTL); kendiliğinden
 * yenileme (polling) kapalıdır: açık bırakılan sekme 12 saatlik (720 dk) hareketsizlik sınırını (TG-SEC-04) aşmasın.
 *
 * Yönetici: etkin kullanıcı, bugünkü işlem ve son 24 saatteki başarısız giriş sayısı. Editör: bugünkü kendi
 * işlemleri. Dalga D3 içerik sayılarını stats() listesine ekler (cachedCount ile).
 */
class OverviewStats extends StatsOverviewWidget
{
    public const int CACHE_TTL = 60;

    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 0;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $heading = 'Genel durum';

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [];
        }

        if ($user->isActiveAdmin()) {
            return [
                Stat::make('Etkin kullanıcı', $this->cachedCount('users-active', fn (): int => User::query()->where('is_active', true)->count())),
                Stat::make('Bugünkü işlem', $this->cachedCount('audit-today', fn (): int => AuditLog::query()->where('created_at', '>=', $this->startOfToday())->count()))
                    ->description('Denetim kaydındaki bugünkü kayıtlar'),
                Stat::make('Başarısız giriş', $this->cachedCount('login-failed-24h', fn (): int => AuditLog::query()
                    ->where('action', AuditAction::LoginFailed)
                    ->where('created_at', '>=', Carbon::now()->subDay())
                    ->count()))
                    ->description('Son 24 saat'),
            ];
        }

        return [
            Stat::make('Bugünkü işlemleriniz', $this->cachedCount('audit-today-user-'.$user->id, fn (): int => AuditLog::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', $this->startOfToday())
                ->count())),
        ];
    }

    /**
     * @param  Closure(): int  $count
     */
    protected function cachedCount(string $key, Closure $count): int
    {
        /** @var int */
        return Cache::remember('dashboard:'.$key, self::CACHE_TTL, $count);
    }

    /**
     * Bugünün başlangıcı gösterim saat diliminde (Europe/Istanbul), UTC olarak.
     */
    private function startOfToday(): Carbon
    {
        $timezone = config('app.display_timezone');

        return Carbon::now(is_string($timezone) ? $timezone : 'Europe/Istanbul')->startOfDay()->utc();
    }
}
