<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Etkin Editör ve Admin yönetir; kalıcı silme yalnızca Admin (ContentPolicy).
 */
final class ArticlePolicy extends ContentPolicy {}
