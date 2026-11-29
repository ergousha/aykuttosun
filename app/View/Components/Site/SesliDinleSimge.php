<?php

declare(strict_types=1);

namespace App\View\Components\Site;

use App\Domain\Media\MediaRole;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;

/**
 * Liste kartlarında "Sesli Dinle" göstergesi (İG §4.2: "listedeki kartında"; K-C0-02):
 *
 *     <x-site.sesli-dinle-simge :record="$article" />
 *
 * Yayımlanmış ses dosyası yoksa hiçbir şey üretmez. Listelerde N+1 olmaması için ->with('media.variants').
 */
final class SesliDinleSimge extends Component
{
    public function __construct(public ?Model $record = null) {}

    public function shouldRender(): bool
    {
        return RecordMedia::first($this->record, MediaRole::Audio) instanceof Media;
    }

    public function render(): View
    {
        return view('components.site.sesli-dinle-simge');
    }
}
