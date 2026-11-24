<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Sohbet serileri (C6): Editör ve Admin yönetir, kalıcı silme yalnızca Admin (ContentPolicy).
 */
final class TalkSeriesPolicy extends ContentPolicy {}
