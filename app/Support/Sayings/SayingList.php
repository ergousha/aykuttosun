<?php

declare(strict_types=1);

namespace App\Support\Sayings;

use App\Domain\Content\ContentOrder;
use App\Models\Saying;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ziyaretçiye görünen sözler, varsayılan site sıralamasıyla (ContentOrder). Ses dosyaları önceden yüklenir (N+1 yok).
 */
final class SayingList
{
    /**
     * @return Collection<int, Saying>
     */
    public function published(): Collection
    {
        return Saying::query()->visible()->with('media.variants')->siteOrdered()->get();
    }

    public function isManualOrder(): bool
    {
        return Saying::listOrder() === ContentOrder::Manual;
    }
}
