<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Events\LegacyEvent;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Event;
use App\Models\TalkSeries;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Eski sitenin etkinlikleri (data.js etkinlikler; D0 LegacyEvent): tarih + saat (İstanbul) → starts_at, bitis →
 * ends_at, yer → medium/location, slug (sohbet serisinin kısa adı) → talk_series_id. Eski sitede başvuru yoktu
 * (registration_required false; YouTube yayınları zaten başvurusuzdur). Geçmiş tarihli etkinlikler de aktarılır
 * (kayıpsız; ziyaretçi sitesi onları "Tamamlandı" gösterir). Anahtar "tarih saat başlık"; aynı başlık ve başlangıç
 * anındaki var olan etkinlik sahiplenilir (K-D0 notu).
 *
 * @extends RecordImporter<Event>
 */
final class EventImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::Event;
    }

    protected function modelClass(): string
    {
        return Event::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $items = [];

        foreach ($dataset->items('etkinlikler') as $index => $legacy) {
            try {
                $attributes = LegacyEvent::toAttributes($legacy);
            } catch (InvalidArgumentException $exception) {
                $context->result($this->type())->fail('etkinlikler['.$index.']: '.$exception->getMessage());

                continue;
            }

            $key = LegacyDataset::text($legacy, 'tarih').' '.LegacyDataset::text($legacy, 'saat').' '.$attributes['title'];
            $seriesSlug = $attributes['talk_series_slug'];
            unset($attributes['talk_series_slug']);

            if (isset($items[$key])) {
                $context->result($this->type())->warn('Kaynakta tekrar eden etkinlik bir kez aktarıldı: '.$key);

                continue;
            }

            $items[$key] = new ImportItem(
                key: $key,
                label: $key,
                content: [...$attributes, 'talk_series_id' => $seriesSlug !== null ? $this->seriesId($seriesSlug, $context) : null],
                createOnly: ['status' => ContentStatus::Published, 'published_at' => $context->options->now()],
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return Event::query()->withTrashed()
            ->where('title', $item->content['title'])
            ->where('starts_at', $item->content['starts_at'])
            ->first();
    }

    private function seriesId(string $slug, ImportContext $context): ?int
    {
        $id = $context->ledger->targetId(LegacyType::TalkSeries, $slug)
            ?? TalkSeries::query()->where('slug', $slug)->value('id');

        if ($id === null) {
            $context->result($this->type())->warn('"'.$slug.'" sohbet serisi bulunamadı; etkinlik serisiz aktarıldı.');
        }

        return is_numeric($id) ? (int) $id : null;
    }
}
