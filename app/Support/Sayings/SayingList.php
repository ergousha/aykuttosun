<?php

declare(strict_types=1);

namespace App\Support\Sayings;

use App\Models\Saying;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ziyaretçiye görünen sözler, paneldeki elle sıralamayla (sort_order). Ses dosyaları önceden yüklenir (N+1 yok).
 */
final class SayingList
{
    /**
     * @return Collection<int, Saying>
     */
    public function published(): Collection
    {
        return Saying::query()->visible()->with('media.variants')->orderBy('sort_order')->orderBy('id')->get();
    }
}
