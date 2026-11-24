<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Yalnızca Admin (docs/uygulama-plani.md §4.9).
 */
final class ContactChannelPolicy extends AdminOnlyPolicy {}
