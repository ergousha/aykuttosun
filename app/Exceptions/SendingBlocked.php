<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * WhatsApp gönderimi başlatılamadı (gönderim kapalı, ayar eksik, şablon pasif, etkinlik iptal …). İleti Türkçedir ve panelde
 * bildirim olarak gösterilir.
 */
final class SendingBlocked extends RuntimeException {}
