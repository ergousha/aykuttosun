<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

use App\Domain\Media\FileSize;
use RuntimeException;

/**
 * PDF'ten taslak üretilemedi (K-C0-09). İleti Türkçedir ve doğrudan editöre gösterilir.
 */
final class PdfDraftFailed extends RuntimeException
{
    public const string ENCRYPTED = 'encrypted';

    public const string NO_TEXT = 'no-text';

    public const string TOO_LARGE = 'too-large';

    public const string UNREADABLE = 'unreadable';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function encrypted(): self
    {
        return new self('PDF şifreli veya korumalı olduğu için metni okunamadı. Korumasız bir kopyasını yükleyin.', self::ENCRYPTED);
    }

    public static function noText(): self
    {
        return new self('PDF\'te seçilebilir metin bulunamadı (taranmış bir görüntü olabilir). Metin içeren bir PDF yükleyin veya metni elle girin.', self::NO_TEXT);
    }

    public static function tooLarge(int $maxBytes): self
    {
        return new self('PDF taslak için çok büyük (en fazla '.FileSize::human($maxBytes).'). Belgeyi bölümler hâlinde yükleyin.', self::TOO_LARGE);
    }

    public static function unreadable(): self
    {
        return new self('PDF okunamadı; dosya bozuk veya desteklenmeyen bir biçimde olabilir.', self::UNREADABLE);
    }
}
