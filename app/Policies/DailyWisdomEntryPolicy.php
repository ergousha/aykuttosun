<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Etkin Editör ve Admin yönetir; kalıcı silme yalnızca Admin (ContentPolicy, plan §4.9).
 */
final class DailyWisdomEntryPolicy extends ContentPolicy {}
