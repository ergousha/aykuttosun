<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Eserler (Külliyat › Eserler, İG §4.5): etkin Editör ve Admin ekler, düzenler, sıralar, çöp kutusuna atar ve
 * geri yükler; kalıcı silme yalnızca Admin'dir (ContentPolicy).
 */
final class BookPolicy extends ContentPolicy {}
