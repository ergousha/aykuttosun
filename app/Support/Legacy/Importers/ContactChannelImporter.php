<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyContactChannels;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Models\ContactChannel;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * data.js "iletisim" → iletişim kanalları (LegacyContactChannels). SiteShellSeeder'ın kurduğu kanal aynı grup ve
 * türdeyse sahiplenilir (K-B3-03: aktarım tohumun kanallarını yinelemez).
 *
 * @extends RecordImporter<ContactChannel>
 */
final class ContactChannelImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::ContactChannel;
    }

    protected function modelClass(): string
    {
        return ContactChannel::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $items = [];

        foreach (LegacyContactChannels::fromLegacy($dataset->map('iletisim')) as $key => $channel) {
            $sortOrder = $channel['sort_order'];
            unset($channel['sort_order']);

            $items[$key] = new ImportItem(
                key: $key,
                label: $channel['group']->getLabel().' › '.$channel['label'],
                content: $channel,
                createOnly: ['sort_order' => $sortOrder, 'is_active' => true],
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return ContactChannel::query()
            ->where('group', $item->content['group'])
            ->where('type', $item->content['type'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }
}
