<?php

declare(strict_types=1);

namespace App\Domain\Pages;

use DomainException;

/**
 * Sistem sayfası (biyografi, iletişim, uygulama rehberi) silinmek istendi. Eski adresler (plan §4.12) bu
 * kayıtlara bağlıdır; panel bu işlemi zaten sunmaz (PagePolicy), model son savunma hattı olarak reddeder.
 */
final class SystemPageProtected extends DomainException
{
    public static function deletion(PageTemplate $template): self
    {
        return new self(sprintf('“%s” bir sistem sayfasıdır ve silinemez.', $template->getLabel()));
    }
}
