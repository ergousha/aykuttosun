<?php

declare(strict_types=1);

namespace App\View\Components\Site;

use App\Domain\Media\MediaRole;
use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;

/**
 * "PDF olarak indir" düğmesi (İG §4.2, K-C0-02); eski makale sayfasındaki satırın karşılığı
 * (<p class="download-row"><a class="btn sm" … download>):
 *
 *     <x-site.pdf-indir :record="$article" />
 *     <div class="r-end"><x-site.pdf-indir :record="$book" :bare="true" class="btn-gold" label="Bu risaleyi PDF olarak indir" /></div>
 *
 * Yayımlanmış PDF yoksa hiçbir şey üretmez. Ek öznitelikler (class …) bağlantıya yazılır.
 */
final class PdfIndir extends Component
{
    public readonly ?Media $pdf;

    public function __construct(
        public ?Model $record = null,
        public string $label = 'PDF olarak indir',
        public bool $bare = false,
    ) {
        $this->pdf = RecordMedia::first($record, MediaRole::Pdf);
    }

    public function shouldRender(): bool
    {
        return $this->pdf instanceof Media;
    }

    public function render(): View
    {
        return view('components.site.pdf-indir');
    }
}
