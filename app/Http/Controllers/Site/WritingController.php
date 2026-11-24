<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Writings\WritingPages;
use Illuminate\Contracts\View\View;

/**
 * /makaleler, /makale/{slug}, /denemeler, /deneme/{slug} (C2). Taslak, zamanlanmış (vakti gelmemiş), arşiv ve çöp
 * kutusundaki yazı 404'tür.
 *
 * Tür rotada varsayılan değerdir (->defaults('tur', 'makale')); Laravel denetleyiciye parametreleri konumla verir ve
 * varsayılanlar yol parametrelerinden sonra gelir, bu yüzden tür son parametredir.
 */
final class WritingController extends Controller
{
    public function __construct(private readonly WritingPages $pages) {}

    public function index(string $tur): View
    {
        return $this->pages->list(WritingPages::type($tur));
    }

    public function show(string $slug, string $tur): View
    {
        return $this->pages->show(WritingPages::type($tur), $slug);
    }
}
