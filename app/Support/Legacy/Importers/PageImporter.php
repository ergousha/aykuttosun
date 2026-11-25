<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Legacy\LegacyType;
use App\Domain\Media\MediaRole;
use App\Domain\Pages\LegacyPages;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Models\Page;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\LegacyPublication;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Sistem sayfaları (C7; K-C7-08): biyografi (data.js bio, bioAyet + portre), iletişim ve uygulama rehberi (eski
 * sayfaların metni, LegacyPages). Şablon başına tek kayıt olduğundan (K-C7-03) PageSeeder'ın kurduğu sayfa
 * şablonuyla sahiplenilir.
 *
 * @extends RecordImporter<Page>
 */
final class PageImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::Page;
    }

    protected function modelClass(): string
    {
        return Page::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $items = [];

        foreach (LegacyPages::systemPages($dataset->data()) as $template => $attributes) {
            $pageTemplate = PageTemplate::from($template);

            $items[$template] = new ImportItem(
                key: $template,
                label: $attributes['title'].' ('.$pageTemplate->path('').')',
                content: $attributes,
                createOnly: [
                    'template' => $pageTemplate,
                    'status' => ContentStatus::Published,
                    'published_at' => LegacyPublication::at(LegacyPublication::DEFAULT_AT),
                ],
                media: $pageTemplate === PageTemplate::Biography ? [MediaRole::Portrait->value => LegacyMediaCatalog::PORTRAIT] : [],
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return Page::query()->withTrashed()->where('template', $item->key)->first();
    }
}
