<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Medya kütüphanesi (TG-SEC-12, docs/uygulama-plani.md §4.9): etkin Editör ve Admin görür, yükler,
 * düzenler, siler ve geri yükler; kalıcı silme yalnızca Admin'dir. Kullanımdaki medya kimse tarafından
 * silinemez (Media modeli MediaInUse fırlatır). Logolar medya değil site ayarıdır (B3).
 */
final class MediaPolicy extends ContentPolicy {}
