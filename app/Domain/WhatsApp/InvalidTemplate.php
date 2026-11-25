<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use RuntimeException;

/**
 * Şablon doldurulamadı (eksik zorunlu değer, yer tutucu sayısı uyuşmuyor …). İleti Türkçedir ve panelde gösterilir.
 */
final class InvalidTemplate extends RuntimeException {}
