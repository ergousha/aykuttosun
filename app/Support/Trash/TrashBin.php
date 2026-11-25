<?php

declare(strict_types=1);

namespace App\Support\Trash;

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaInUse;
use App\Domain\Operations\OperationSettings;
use App\Domain\Pages\SystemPageProtected;
use App\Domain\Settings\Settings;
use App\Domain\Text\TurkishNormalizer;
use App\Exceptions\TrashActionFailed;
use App\Models\Media;
use App\Models\User;
use App\Support\Content\ContentModels;
use App\Support\Operations\RecordLabels;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Çöp Kutusu (İG §3 "Çöp Kutusu Koruması", TG-DB-10, plan §6; docs/kararlar.md K-D3-03): bütün içerik türlerinin
 * (ContentType kayıtlı, SoftDeletes kullanan modeller) ve medyanın çöp kutusundaki kayıtları tek listede; geri
 * yükleme ve kalıcı silme her zaman modelin policy'sinden ve model üzerinden (olaylar, denetim kaydı, medya bağları
 * ve dosyalar; K-B2-01) geçer. Ayardaki gün sayısı (trash.retention_days, varsayılan 30) dolan kayıtlar
 * zamanlayıcıyla kalıcı silinir (purgeExpired).
 *
 * Sürüm geçmişi (revisions) kalıcı silmede SİLİNMEZ: TG-DB-09 gereği uygulama o tabloda silme yapmaz.
 */
final readonly class TrashBin
{
    public const string MEDIA_KEY = 'medya';

    /** Kalıcı silme sırası: başka kayıtların bağlı olduğu türler en sona (seri eserlerden, medya içeriklerden sonra). */
    public const array PURGE_LAST = ['kulliyat-serisi', self::MEDIA_KEY];

    public function __construct(
        private ContentModels $models,
        private Settings $settings,
        private Gate $gate,
    ) {}

    /**
     * @return array<string, TrashType> anahtar → tür; kalıcı silme sırasıyla
     */
    public function types(): array
    {
        $types = [];

        foreach (ContentType::cases() as $type) {
            $class = $this->models->classFor($type);

            if ($class !== null && $this->softDeletes($class)) {
                $types[$type->value] = new TrashType($type->value, $type->label(), $class, RecordLabels::columns($type));
            }
        }

        $types[self::MEDIA_KEY] = new TrashType(self::MEDIA_KEY, 'Medya', Media::class, ['id', 'title', 'original_name', 'deleted_at']);

        uksort($types, static fn (string $a, string $b): int => (int) in_array($a, self::PURGE_LAST, true) <=> (int) in_array($b, self::PURGE_LAST, true)
            ?: array_search($a, self::PURGE_LAST, true) <=> array_search($b, self::PURGE_LAST, true));

        return $types;
    }

    /**
     * @return array<string, string> anahtar → etiket
     */
    public function typeOptions(): array
    {
        $options = [];

        foreach ($this->types() as $key => $type) {
            $options[$key] = $type->label;
        }

        asort($options);

        return $options;
    }

    public function retentionDays(): int
    {
        return OperationSettings::clampRetentionDays($this->settings->get(OperationSettings::TRASH_RETENTION_DAYS, OperationSettings::DEFAULT_TRASH_RETENTION_DAYS));
    }

    /**
     * Çöp kutusundaki kayıtlar, en son silinen önce. Ad araması Türkçe normalleştirmeyle (İ/ı, şapkalı harf).
     *
     * @return Collection<int, TrashItem>
     */
    public function items(?string $typeKey = null, ?string $search = null): Collection
    {
        $retention = $this->retentionDays();
        $needle = $search === null ? '' : $this->fold($search);
        $items = collect();

        foreach ($this->types() as $key => $type) {
            if (! in_array($typeKey, [null, '', $key], true)) {
                continue;
            }

            foreach ($this->trashedQuery($type)->get($type->columns) as $record) {
                $deletedAt = $record->getAttribute('deleted_at');

                if (! $deletedAt instanceof CarbonInterface) {
                    continue;
                }

                $title = RecordLabels::title($record);

                if ($needle !== '' && ! str_contains($this->fold($title), $needle)) {
                    continue;
                }

                $deleted = CarbonImmutable::instance($deletedAt);
                $items->push(new TrashItem($type, $this->keyOf($record), $title, $deleted, $deleted->addDays($retention)));
            }
        }

        return $items->sortByDesc(static fn (TrashItem $item): int => $item->deletedAt->getTimestamp())->values();
    }

    public function count(): int
    {
        $count = 0;

        foreach ($this->types() as $type) {
            $count += $this->trashedQuery($type)->count();
        }

        return $count;
    }

    /**
     * "tür:kimlik" anahtarındaki çöp kutusu kaydı.
     */
    public function find(string $key): ?Model
    {
        [$typeKey, $id] = array_pad(explode(':', $key, 2), 2, '');
        $type = $this->types()[$typeKey] ?? null;

        if ($type === null || ! ctype_digit($id)) {
            return null;
        }

        return $this->trashedQuery($type)->whereKey((int) $id)->first();
    }

    public function canRestore(User $user, Model $record): bool
    {
        return $this->gate->forUser($user)->allows('restore', $record);
    }

    public function canForceDelete(User $user, Model $record): bool
    {
        return $this->gate->forUser($user)->allows('forceDelete', $record);
    }

    /**
     * @throws TrashActionFailed
     */
    public function restore(User $user, Model $record): void
    {
        if (! $this->canRestore($user, $record)) {
            throw new TrashActionFailed('Bu kaydı geri yükleme yetkiniz yok.');
        }

        if (! method_exists($record, 'restore') || $record->restore() === false) {
            throw new TrashActionFailed('Kayıt geri yüklenemedi.');
        }
    }

    /**
     * @throws TrashActionFailed
     */
    public function forceDelete(User $user, Model $record): void
    {
        if (! $this->canForceDelete($user, $record)) {
            throw new TrashActionFailed('Kalıcı silme yalnızca Yönetici içindir; bu kaydı kalıcı silemezsiniz.');
        }

        $this->forceDeleteRecord($record);
    }

    /**
     * Saklama süresi dolan kayıtları kalıcı siler (zamanlayıcı, TG-DB-10). Her kayıt model üzerinden silinir:
     * medya bağları ve dosyaları kalkar, denetim kaydına "Kalıcı silme" (Sistem) düşer. Silinemeyen kayıt (ör. hâlâ
     * kullanılan medya, eseri olan seri) atlanır ve günlüğe yazılır. $deadline (Unix zamanı, saniye) geçerse durur;
     * kalanlar sonraki çalışmada silinir.
     */
    public function purgeExpired(?CarbonInterface $now = null, ?float $deadline = null): TrashPurgeResult
    {
        $cutoff = ($now ?? Carbon::now())->copy()->subDays($this->retentionDays());
        $result = new TrashPurgeResult;

        foreach ($this->types() as $key => $type) {
            $ids = $this->trashedQuery($type)->where('deleted_at', '<=', $cutoff)->orderBy('deleted_at')->pluck('id');

            foreach ($ids as $id) {
                if ($deadline !== null && microtime(true) >= $deadline) {
                    $result->completed = false;

                    return $result;
                }

                $record = $this->trashedQuery($type)->whereKey($id)->first();

                if ($record === null) {
                    continue;
                }

                try {
                    $this->forceDeleteRecord($record);
                    $result->deleted++;
                    $result->byType[$key] = ($result->byType[$key] ?? 0) + 1;
                } catch (Throwable $exception) {
                    $result->skipped++;
                    Log::warning('Çöp kutusu: süresi dolan kayıt kalıcı silinemedi.', [
                        'type' => $key,
                        'id' => $id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }

        return $result;
    }

    /**
     * @throws TrashActionFailed
     */
    private function forceDeleteRecord(Model $record): void
    {
        try {
            $deleted = $record->forceDelete();
        } catch (TrashActionFailed $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new TrashActionFailed($this->failureMessage($exception), $exception->getCode(), previous: $exception);
        }

        if ($deleted === false) {
            throw new TrashActionFailed('Kayıt kalıcı silinemedi: başka kayıtlar ona bağlı (ör. eseri olan seri).');
        }
    }

    private function failureMessage(Throwable $exception): string
    {
        // Modüllerin kural ihlalleri Türkçe ve kullanıcıya gösterilebilir; diğer hatalar (veritabanı …) gösterilmez.
        return match (true) {
            $exception instanceof MediaInUse, $exception instanceof SystemPageProtected => $exception->getMessage(),
            $exception instanceof ValidationException => implode(' ', $exception->validator->errors()->all()),
            default => 'Kayıt kalıcı silinemedi.',
        };
    }

    /**
     * @return Builder<Model>
     */
    private function trashedQuery(TrashType $type): Builder
    {
        /** @var Builder<Model> $query */
        $query = $type->modelClass::query();

        /** @phpstan-ignore method.notFound (SoftDeletes kullanan modeller; types() bunu denetler) */
        return $query->onlyTrashed();
    }

    /**
     * Arama için katlama: Türkçe küçük harf ve şapka sadeleştirme (TG-DB-06), ardından veritabanı karşılaştırması
     * (utf8mb4_unicode_ci) gibi ş/s, ı/i, ü/u farkı da yok sayılır.
     */
    private function fold(string $text): string
    {
        return Str::ascii(TurkishNormalizer::searchable($text));
    }

    private function keyOf(Model $record): int
    {
        $key = $record->getKey();

        return is_numeric($key) ? (int) $key : 0;
    }

    /**
     * @param  class-string<Model>  $class
     */
    private function softDeletes(string $class): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($class), true);
    }
}
