<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\ContentHash;
use App\Domain\Legacy\FormatProfile;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Legacy\TypeResult;
use App\Domain\Media\MediaRole;
use App\Models\Concerns\HasMedia;
use App\Models\LegacyImport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Eloquent kayıtlarının ortak aktarım akışı (TG-DB-12; docs/kararlar.md K-D4-03):
 *
 *   1. Öğe aktarım kaydıyla (legacy_imports) bulunur; yoksa doğal anahtarıyla (slug, şablon, metin …) var olan kayıt
 *      aranır (tohumun veya elle girilmiş kaydın sahiplenilmesi); o da yoksa kayıt oluşturulur.
 *   2. Aktarılmış kaydın içerik alanlarının özeti kayıttaki target_hash'ten farklıysa kayıt panelde düzenlenmiştir:
 *      --force olmadan dokunulmaz ("atlandı"). Sahiplenilen kaydın içeriği kaynaktan farklıysa da aynısı.
 *   3. Aksi hâlde içerik alanları kaynakla eşitlenir (değişen yoksa yazılmaz: "değişmedi"), medya bağları kurulur ve
 *      aktarım kaydı yenilenir. Yayın durumu, yayın tarihi ve sıra yalnızca oluştururken yazılır.
 *   4. Çöp kutusundaki kayda --force olmadan dokunulmaz; --force geri yükler.
 *
 * verify() yazmadan aynı eşlemeyi denetler: hedef var mı, içerik kaynakla aynı mı, biçim özeti eşit mi, medya bağlı mı.
 *
 * @template TModel of Model
 */
abstract class RecordImporter implements TypeImporter
{
    /**
     * @return class-string<TModel>
     */
    abstract protected function modelClass(): string;

    /**
     * @return array<string, ImportItem> anahtar → öğe, aktarım sırasıyla
     */
    abstract protected function items(LegacyDataset $dataset, ImportContext $context): array;

    /**
     * Aktarım kaydı olmayan öğenin hedefte zaten var olan karşılığı (çöp kutusundakiler dahil).
     *
     * @return TModel|null
     */
    abstract protected function existing(ImportItem $item): ?Model;

    /**
     * Hedef kaydın biçim özeti (öğenin profile'ı varsa karşılaştırılır).
     *
     * @param  TModel  $model
     */
    protected function targetProfile(Model $model): ?FormatProfile
    {
        return null;
    }

    public function import(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());

        foreach ($this->items($dataset, $context) as $item) {
            try {
                DB::transaction(fn () => $this->importItem($item, $context, $result));
            } catch (ValidationException $exception) {
                $result->fail($item->label.': '.implode(' ', array_map(strval(...), array_merge(...array_values($exception->errors())))));
            } catch (Throwable $exception) {
                $result->fail($item->label.': '.$exception->getMessage());
            }
        }
    }

    public function verify(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());
        $result->source = 0;
        $result->target = 0;
        $result->formatChecked = 0;

        foreach ($this->items($dataset, $context) as $item) {
            $result->source++;
            $entry = $context->ledger->entry($this->type(), $item->key);
            $model = $context->ledger->target($this->type(), $item->key, $this->modelClass());

            if (! $model instanceof Model) {
                $model = $this->existing($item);

                if ($model instanceof Model && ! $entry instanceof LegacyImport) {
                    $result->warn($item->label.': aktarım kaydı yok; aynı anahtarlı var olan kayıt denetlendi.');
                }
            }

            if (! $model instanceof Model) {
                $result->fail($item->label.': hedefte yok.');

                continue;
            }

            if ($this->isTrashed($model)) {
                $result->fail($item->label.': çöp kutusunda.');

                continue;
            }

            $result->target++;

            if ($entry instanceof LegacyImport && $entry->target_hash !== null && ! hash_equals($entry->target_hash, $this->hash($model, $item))) {
                $result->warn($item->label.': panelde düzenlenmiş; içerik ve biçim denetimi atlandı.');

                continue;
            }

            if ($this->checkContent($model, $item, $result) && $this->checkMedia($model, $item, $context, $result)) {
                $result->formatChecked++;
            }
        }
    }

    /**
     * @param  TModel  $model
     */
    protected function hash(Model $model, ImportItem $item): string
    {
        return ContentHash::of($model->only($item->fields()));
    }

    /**
     * Kaydetmeden hemen önce (yeni ve var olan kayıt); ör. şablon gibi yalnızca oluşturmada yazılan zorunlu alanlar.
     *
     * @param  TModel  $model
     */
    protected function beforeSave(Model $model, ImportItem $item, bool $creating): void {}

    private function importItem(ImportItem $item, ImportContext $context, TypeResult $result): void
    {
        $type = $this->type();
        $ledger = $context->ledger;
        $force = $context->options->force;
        $entry = $ledger->entry($type, $item->key);
        $model = $ledger->target($type, $item->key, $this->modelClass());
        $adopted = false;

        if (! $model instanceof Model) {
            $model = $this->existing($item);
            $adopted = $model instanceof Model;
            $entry = null;
        }

        if (! $model instanceof Model) {
            $class = $this->modelClass();
            $model = new $class;
            $model->forceFill([...$item->createOnly, ...$item->content]);
            $this->beforeSave($model, $item, true);
            $model->save();
            $media = $this->syncMedia($model, $item, null, $context, $result);
            $ledger->record($type, $item->key, $model, $item->sourceHash(), $this->hash($model->refresh(), $item), ['media' => $media]);
            $result->created++;

            return;
        }

        if ($this->isTrashed($model) && ! $force) {
            $result->skipped++;
            $result->warn($item->label.': çöp kutusunda; dokunulmadı (geri yüklemek için --force).');

            return;
        }

        if (! $adopted && $entry instanceof LegacyImport && $entry->target_hash !== null && ! hash_equals($entry->target_hash, $this->hash($model, $item)) && ! $force) {
            $result->skipped++;
            $result->warn($item->label.': panelde düzenlenmiş; dokunulmadı (üzerine yazmak için --force).');

            return;
        }

        $restored = false;

        if ($this->isTrashed($model) && method_exists($model, 'restore')) {
            $model->restore();
            $restored = true;
        }

        $model->forceFill($item->content);

        // Sahiplenilen kayıtta yalnızca boş alanlar doldurulabilir; dolu ve farklı alan editörün (veya tohumun) kararıdır.
        $conflicts = $adopted ? $this->conflictingFields($model) : [];

        if ($conflicts !== [] && ! $force) {
            $fields = implode(', ', $conflicts);
            $result->skipped++;
            $result->warn($item->label.': aynı anahtarlı kayıt zaten var ve içeriği farklı ('.$fields.'); dokunulmadı (üzerine yazmak için --force).');

            return;
        }

        $changed = $model->isDirty();

        if ($changed) {
            $this->beforeSave($model, $item, false);
            $model->save();
        }

        $meta = $entry instanceof LegacyImport ? $entry->meta : null;
        /** @var array<string, int>|null $previousMedia */
        $previousMedia = is_array($meta) && is_array($meta['media'] ?? null) ? $meta['media'] : null;
        $media = $this->syncMedia($model, $item, $previousMedia, $context, $result);
        $mediaChanged = $media !== ($previousMedia ?? []);
        $ledger->record($type, $item->key, $model, $item->sourceHash(), $this->hash($model->refresh(), $item), ['media' => $media]);

        if ($changed || $restored || $mediaChanged) {
            $result->updated++;
        } else {
            $result->unchanged++;
        }
    }

    /**
     * Rol başına: rol boşsa, önceki aktarımın bağladığı dosyadaysa veya --force verildiyse eski verinin dosyasına
     * bağlanır; editörün seçtiği başka dosyaya dokunulmaz (uyarı).
     *
     * @param  TModel  $model
     * @param  array<string, int>|null  $previous  önceki aktarımın bağladığı medya (rol → kimlik)
     * @return array<string, int> bu aktarımın bağladığı/bağlı bıraktığı medya
     */
    private function syncMedia(Model $model, ImportItem $item, ?array $previous, ImportContext $context, TypeResult $result): array
    {
        $linked = $previous ?? [];

        if (! $context->options->media || $item->media === [] || ! in_array(HasMedia::class, class_uses_recursive($model), true)) {
            return $linked;
        }

        foreach ($item->media as $roleValue => $mediaKey) {
            $role = MediaRole::from($roleValue);
            $mediaId = $context->ledger->targetId(LegacyType::Media, $mediaKey);

            if ($mediaId === null) {
                continue;
            }

            $current = $this->mediaIds($model, $role);

            if ($current === [$mediaId]) {
                $linked[$roleValue] = $mediaId;

                continue;
            }

            if ($current === [] || $current === [($previous[$roleValue] ?? null)] || $context->options->force) {
                if (method_exists($model, 'syncMedia')) {
                    $model->syncMedia($role, $mediaId);
                }

                $linked[$roleValue] = $mediaId;

                continue;
            }

            $result->warn($item->label.': '.$role->label().' alanında başka bir dosya seçili; dokunulmadı (değiştirmek için --force).');
        }

        return $linked;
    }

    /**
     * @param  TModel  $model
     */
    private function checkContent(Model $model, ImportItem $item, TypeResult $result): bool
    {
        $copy = clone $model;
        $copy->forceFill($item->content);

        if ($copy->isDirty()) {
            $result->fail($item->label.': içerik kaynakla aynı değil ('.implode(', ', array_keys($copy->getDirty())).').');

            return false;
        }

        if ($item->profile instanceof FormatProfile) {
            $target = $this->targetProfile($model);
            $differences = $target instanceof FormatProfile ? $item->profile->differences($target) : ['hedefin biçim özeti çıkarılamadı'];

            if ($differences !== []) {
                $result->fail($item->label.': biçim farkı: '.implode('; ', $differences).'.');

                return false;
            }
        }

        return true;
    }

    /**
     * @param  TModel  $model
     */
    private function checkMedia(Model $model, ImportItem $item, ImportContext $context, TypeResult $result): bool
    {
        if (! $context->options->media || $item->media === [] || ! in_array(HasMedia::class, class_uses_recursive($model), true)) {
            return true;
        }

        $ok = true;

        foreach ($item->media as $roleValue => $mediaKey) {
            $role = MediaRole::from($roleValue);
            $mediaId = $context->ledger->targetId(LegacyType::Media, $mediaKey);
            $current = $this->mediaIds($model, $role);

            if ($mediaId !== null && in_array($mediaId, $current, true)) {
                continue;
            }

            if ($current !== []) {
                $result->warn($item->label.': '.$role->label().' alanında eski sitedekinden farklı bir dosya seçili.');

                continue;
            }

            $result->fail($item->label.': '.$role->label().' bağlı değil.');
            $ok = false;
        }

        return $ok;
    }

    /**
     * Doldurulmuş ve değeri değişecek alanlar (boş alanın doldurulması çakışma değildir).
     *
     * @return list<string>
     */
    private function conflictingFields(Model $model): array
    {
        $conflicts = [];

        foreach (array_keys($model->getDirty()) as $field) {
            $original = $model->getOriginal($field);

            if (! in_array($original, [null, '', []], true)) {
                $conflicts[] = $field;
            }
        }

        return $conflicts;
    }

    /**
     * @return list<int>
     */
    private function mediaIds(Model $model, MediaRole $role): array
    {
        $ids = method_exists($model, 'mediaIdsFor') ? $model->mediaIdsFor($role) : [];

        return is_array($ids) ? array_values(array_map(intval(...), array_filter($ids, is_numeric(...)))) : [];
    }

    private function isTrashed(Model $model): bool
    {
        return method_exists($model, 'trashed') && $model->trashed();
    }
}
