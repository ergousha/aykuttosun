<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Press\PressPages;
use Illuminate\Contracts\View\View;

/**
 * İmzalı ve süreli önizleme (/onizleme/basinda/{id}, TG-APP-03): taslak/zamanlanmış/arşiv/çöp de açılır.
 */
final class PressPublicationPreviewController extends Controller
{
    public function __construct(private readonly PressPages $pages) {}

    public function __invoke(int $id): View
    {
        return $this->pages->preview($id);
    }
}
