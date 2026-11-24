<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Menü öğeleri menüyle birlikte yönetilir; yalnızca Admin (docs/uygulama-plani.md §4.9).
 */
final class MenuItemPolicy extends AdminOnlyPolicy {}
