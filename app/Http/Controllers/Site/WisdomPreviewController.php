<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Hadith;
use App\Models\Verse;
use App\Support\Content\PreviewRecords;
use Illuminate\Contracts\View\View;

/**
 * Âyet ve hadis önizlemesi (TG-APP-03): taslak ve zamanlanmış kayıt da ana sayfadaki kartıyla gösterilir.
 * Tür rotanın varsayılanından gelir (/onizleme/ayet/{id} → "ayet", /onizleme/hadis/{id} → "hadis").
 */
final class WisdomPreviewController extends Controller
{
    // Rota parametreleri sırayla verilir: önce adresteki {id}, sonra varsayılan "type".
    public function __invoke(PreviewRecords $records, string $id, string $type): View
    {
        return view('site.gunluk-hikmet.onizleme', [
            'verse' => $type === 'ayet' ? $records->record(Verse::class, $id) : null,
            'hadith' => $type === 'hadis' ? $records->record(Hadith::class, $id) : null,
        ]);
    }
}
