<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Çöp kutusu işlemi yapılamadı (Türkçe, kullanıcıya gösterilebilir ileti).
 */
final class TrashActionFailed extends RuntimeException {}
