<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Models\ScheduledTaskRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Zamanlanmış işlerin son çalışması (scheduled_task_runs; özet ekranı, TG-APP-05). Laravel'in ScheduledTask*
 * olaylarından App\Listeners\RecordScheduledTaskRun yazar; adı olmayan iş kaydedilmez. Kayıt hatası işi
 * etkilemez (ör. migration öncesi tablo yok).
 */
final class ScheduledTaskRuns
{
    /** Bilinen işlerin Türkçe adları (routes/console.php ->name()). */
    public const array LABELS = [
        'post-deploy' => 'Deploy sonrası adımlar',
        'queue-work' => 'Kuyruk',
        'backup' => 'Yedek',
        'trash-purge' => 'Çöp kutusu temizliği',
        'participant-anonymization' => 'Katılımcı anonimleştirme',
        'whatsapp-scheduled-sends' => 'Zamanlanmış WhatsApp gönderimi',
        'whatsapp-prune-webhooks' => 'WhatsApp bildirim kayıtlarının temizliği',
    ];

    public static function label(string $name): string
    {
        return self::LABELS[$name] ?? (str_contains($name, 'anonim') || str_contains($name, 'anonymi') ? 'Katılımcı anonimleştirme' : $name);
    }

    public function started(string $name): void
    {
        $this->write($name, static function (ScheduledTaskRun $run): void {
            $run->last_started_at = Carbon::now();
        });
    }

    public function succeeded(string $name, float $runtimeSeconds): void
    {
        $this->write($name, static function (ScheduledTaskRun $run) use ($runtimeSeconds): void {
            $now = Carbon::now();
            $run->last_finished_at = $now;
            $run->last_succeeded_at = $now;
            $run->last_runtime_ms = (int) round(max(0, $runtimeSeconds) * 1000);
        });
    }

    public function failed(string $name, Throwable $exception): void
    {
        $this->write($name, static function (ScheduledTaskRun $run) use ($exception): void {
            $now = Carbon::now();
            $run->last_finished_at = $now;
            $run->last_failed_at = $now;
            $run->last_error = Str::limit(class_basename($exception).': '.$exception->getMessage(), 480);
        });
    }

    public function find(string $name): ?ScheduledTaskRun
    {
        return ScheduledTaskRun::query()->where('name', $name)->first();
    }

    /**
     * Adında verilen parçayı geçiren son çalışan iş (ör. "anonim": D1'in anonimleştirme işi).
     */
    public function findMatching(string ...$needles): ?ScheduledTaskRun
    {
        $query = ScheduledTaskRun::query();
        $query->where(static function ($query) use ($needles): void {
            foreach ($needles as $needle) {
                $query->orWhere('name', 'like', '%'.$needle.'%');
            }
        });

        return $query->orderByDesc('last_started_at')->first();
    }

    /**
     * @param  callable(ScheduledTaskRun): void  $change
     */
    private function write(string $name, callable $change): void
    {
        rescue(static function () use ($name, $change): void {
            $run = ScheduledTaskRun::query()->firstOrNew(['name' => Str::limit($name, 120, '')]);
            $change($run);
            $run->save();
        }, report: false);
    }
}
