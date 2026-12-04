<?php

declare(strict_types=1);

namespace App\Domain\Members;

/**
 * Üye e-posta adresi değer nesnesi: boşluklar kırpılır, küçük harfe çevrilir, biçim ve uzunluk denetlenir.
 */
final readonly class MemberEmail implements \Stringable
{
    public const int MAX_LENGTH = 190;

    private function __construct(private string $value) {}

    public static function parse(string $input): self
    {
        $normalized = mb_strtolower(trim($input));

        if ($normalized === '' || mb_strlen($normalized) > self::MAX_LENGTH || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidMemberEmail('Geçerli bir e-posta adresi girin.');
        }

        return new self($normalized);
    }

    public static function tryParse(?string $input): ?self
    {
        if ($input === null || trim($input) === '') {
            return null;
        }

        try {
            return self::parse($input);
        } catch (InvalidMemberEmail) {
            return null;
        }
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
