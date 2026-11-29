<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Şiirler (Yazılar › Şiirler): etkin Editör ve Admin yönetir; kalıcı silme yalnızca Admin (ContentPolicy).
 */
final class PoemPolicy extends ContentPolicy {}
