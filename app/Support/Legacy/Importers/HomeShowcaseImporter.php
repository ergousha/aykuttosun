<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Content\ContentType;
use App\Domain\Legacy\ContentHash;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Models\Article;
use App\Models\Essay;
use App\Models\HomeFeaturedItem;
use App\Models\Poem;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\TypeImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Ana sayfa "Okuma Köşesi" (docs/kararlar.md K-DD-05). Eski ana sayfa D.makaleler[0], D.denemeler[0] ve D.siirler[0]'ı
 * gösteriyordu (origin/legacy assets/app.js P.home). Yeni sitenin öne çıkarma yokken kullandığı "en yeni yazı" kuralı
 * aktarılan veride bunu vermez: eski denemelerin tarihi yoktu (hepsi aynı an), şiirlerin tarihi imzadandır ve eski
 * listenin ilk şiiri en yeni tarihli değildir. Bu yüzden ilk aktarımda, Okuma Köşesi BOŞSA, eski ana sayfanın üç
 * yazısı öne çıkarılan içerik (home_featured_items) olarak yazılır; sonra seçim editöründür (Vitrin ekranı).
 *
 * - Yalnızca bir kez: aktarım kaydı (legacy_imports, tür "vitrin", anahtar makale/deneme/siir) varsa hiçbir şey
 *   yapılmaz ("değişmedi"); editör öne çıkarmaları silse bile yeniden eklenmez.
 * - Okuma Köşesi panelde zaten doluysa dokunulmaz ("atlandı", uyarıyla).
 * - Denetim: yazı hedefte var mı (sayılar), Okuma Köşesi'nde mi (biçim sütunu; değilse uyarı).
 */
final readonly class HomeShowcaseImporter implements TypeImporter
{
    /** Okuma Köşesi sırası: eski data.js anahtarı → içerik türü ve modeli. */
    private const array SLOTS = [
        'makaleler' => [ContentType::Makale, Article::class],
        'denemeler' => [ContentType::Deneme, Essay::class],
        'siirler' => [ContentType::Siir, Poem::class],
    ];

    public function type(): LegacyType
    {
        return LegacyType::HomeShowcase;
    }

    public function import(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());
        $slots = $this->slots($dataset);

        if ($context->ledger->entries($this->type()) !== []) {
            $result->unchanged += count($slots);

            return;
        }

        if (HomeFeaturedItem::query()->exists()) {
            $result->skipped += count($slots);
            $result->warn('Okuma Köşesi panelde seçilmiş; eski ana sayfanın yazıları eklenmedi.');

            return;
        }

        $targets = [];

        foreach ($slots as $key => [$type, $class, $slug]) {
            $target = $slug === '' ? null : $class::query()->where('slug', $slug)->first();

            if (! $target instanceof Model) {
                $result->fail($type->getLabel().' "'.$slug.'": hedefte yok; Okuma Köşesi yazılmadı.');

                return;
            }

            $targets[$key] = [$type, $target, $slug];
        }

        DB::transaction(function () use ($targets, $context, $result): void {
            $order = 0;

            foreach ($targets as $key => [$type, $target, $slug]) {
                HomeFeaturedItem::query()->create(['content_type' => $type, 'content_id' => $target->getKey(), 'sort_order' => ++$order]);
                $context->ledger->record($this->type(), $type->value, $target, ContentHash::of(['kaynak' => $key, 'slug' => $slug]), null);
                $result->created++;
            }
        });
    }

    public function verify(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());
        $slots = $this->slots($dataset);
        $result->source = count($slots);
        $result->target = 0;
        $result->formatChecked = 0;
        $featured = HomeFeaturedItem::query()->get()->map(static fn (HomeFeaturedItem $item): string => $item->reference()->key())->all();

        foreach ($slots as [$type, $class, $slug]) {
            $target = $slug === '' ? null : $class::query()->where('slug', $slug)->first();

            if (! $target instanceof Model) {
                $result->fail($type->getLabel().' "'.$slug.'": hedefte yok.');

                continue;
            }

            $result->target++;

            if (in_array($type->value.':'.$target->getKey(), $featured, true)) {
                $result->formatChecked++;
            } else {
                $result->warn($type->getLabel().' "'.$slug.'": Okuma Köşesi\'nde değil (panelde değiştirilmiş olabilir).');
            }
        }
    }

    /**
     * @return array<string, array{ContentType, class-string<Article|Essay|Poem>, string}>
     */
    private function slots(LegacyDataset $dataset): array
    {
        $slots = [];

        foreach (self::SLOTS as $key => [$type, $class]) {
            $first = $dataset->items($key)[0] ?? [];
            $slots[$key] = [$type, $class, is_array($first) ? LegacyDataset::text($first, 'slug') : ''];
        }

        return $slots;
    }
}
