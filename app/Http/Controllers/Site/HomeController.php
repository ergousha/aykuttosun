<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Content\ContentType;
use App\Http\Controllers\Controller;
use App\Support\DailyWisdom\DailyWisdom;
use App\Support\DailyWisdom\HomeShowcase;
use App\Support\DailyWisdom\ShowcaseItems;
use Illuminate\Contracts\View\View;

/**
 * Ana sayfa (C1, İG §4.1). Sayfa tam sayfa önbelleğine girer; bugünün içeriği İstanbul gece yarısında
 * değiştiği için sonraki gece yarısı önbelleğe işlenir (DailyWisdom::rememberMidnight, K-C1-05).
 */
final class HomeController extends Controller
{
    /** Ana sayfada gösterilen sohbet serisi ve risale sayısı (eski site: 4 + 4). */
    public const int TALKS = 4;

    public const int BOOKS = 4;

    public function __invoke(DailyWisdom $wisdom, ShowcaseItems $items, HomeShowcase $showcase): View
    {
        $wisdom->rememberMidnight();

        return view('site.gunluk-hikmet.home', [
            'wisdom' => $wisdom->forDate(),
            'showcase' => $showcase,
            'reading' => $items->readingCorner(),
            'talks' => $items->listOf(ContentType::Sohbet, self::TALKS, 300),
            'books' => $items->listOf(ContentType::Eser, self::BOOKS, 160),
        ]);
    }
}
