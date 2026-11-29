<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Etkinlikler (İG §4.7.1, plan §4.9): içeriktir; etkin Editör ve Admin yönetir (Zoom bilgileri dahil), kalıcı silme
 * yalnızca Admin (ContentPolicy).
 */
final class EventPolicy extends ContentPolicy {}
