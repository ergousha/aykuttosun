<?php

declare(strict_types=1);

namespace App\Domain\Publishing;

use DomainException;

/**
 * İzin verilmeyen bir yayın durumu geçişi veya geçersiz yayın tarihi. Mesaj Türkçedir ve kullanıcıya
 * gösterilebilir; field() hatanın hangi alana ait olduğunu söyler (status veya published_at).
 */
final class InvalidPublicationException extends DomainException
{
    private function __construct(string $message, private readonly string $field)
    {
        parent::__construct($message);
    }

    public static function transitionNotAllowed(ContentStatus $from, ContentStatus $to): self
    {
        return new self(
            sprintf('"%s" durumundaki içerik "%s" durumuna alınamaz.', $from->getLabel(), $to->getLabel()),
            'status',
        );
    }

    public static function cannotScheduleFrom(ContentStatus $from): self
    {
        return new self(
            sprintf('"%s" durumundaki içerik ileri bir tarihe zamanlanamaz; önce Taslak\'a alın ya da yayın tarihini bugün veya geçmiş bir tarih yapın.', $from->getLabel()),
            'published_at',
        );
    }

    public static function scheduleDateMissing(): self
    {
        return new self('Zamanlanmış yayın için yayın tarihi girilmelidir.', 'published_at');
    }

    public static function scheduleDateNotInFuture(): self
    {
        return new self('Zamanlanmış yayının tarihi ileri bir tarih olmalıdır.', 'published_at');
    }

    public function field(): string
    {
        return $this->field;
    }
}
