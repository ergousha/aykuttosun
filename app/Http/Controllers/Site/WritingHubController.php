<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Writings\WritingPages;
use Illuminate\Contracts\View\View;

/**
 * /yazilar (C2): makale ve deneme kartları, sayılarıyla (şiir kartı C3'ün modeli varsa).
 */
final class WritingHubController extends Controller
{
    public function __invoke(WritingPages $pages): View
    {
        return $pages->hub();
    }
}
