<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Press\PressMedium;
use App\Http\Controllers\Controller;
use App\Support\Press\PressPages;
use Illuminate\Contracts\View\View;

/**
 * /basinda, /basinda/dergiler, /basinda/gazeteler ve /basinda/{slug} (#127).
 * Taslak, zamanlanmış (vakti gelmemiş), arşiv ve çöp kutusundaki kayıt 404'tür.
 */
final class PressPublicationController extends Controller
{
    public function __construct(private readonly PressPages $pages) {}

    public function index(?string $medium = null): View
    {
        if ($medium === null) {
            return $this->pages->list();
        }

        $parsed = PressMedium::tryFrom($medium);
        abort_unless($parsed instanceof PressMedium, 404);

        return $this->pages->list($parsed);
    }

    public function show(string $slug): View
    {
        return $this->pages->show($slug);
    }
}
