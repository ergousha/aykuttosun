<?php

declare(strict_types=1);

namespace App\Domain\Pages;

use App\Domain\Site\ContactGroup;

/**
 * İletişim sayfasının alanları: iki sütunun başlıkları. Kanalların kendisi B3'ün contact_channels tablosundadır
 * (Site › İletişim Kanalları, yalnızca Admin) ve burada tekrar edilmez (K-C7-04).
 */
final readonly class ContactFields implements PageFields
{
    public function __construct(
        public string $schoolHeading = '',
        public string $authorHeading = '',
    ) {}

    /**
     * @param  array<mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        return new self(
            schoolHeading: FieldValues::text($values, 'school_heading'),
            authorHeading: FieldValues::text($values, 'author_heading'),
        );
    }

    /**
     * Eski sitedeki başlıklar (iletisim/index.html).
     */
    public static function legacy(): self
    {
        return new self(ContactGroup::School->getLabel(), ContactGroup::Author->getLabel());
    }

    /**
     * Sütun başlığı; boşsa grubun adı.
     */
    public function heading(ContactGroup $group): string
    {
        $heading = $group === ContactGroup::School ? $this->schoolHeading : $this->authorHeading;

        return $heading !== '' ? $heading : $group->getLabel();
    }

    /**
     * @return array{school_heading: string, author_heading: string}
     */
    public function toArray(): array
    {
        return [
            'school_heading' => $this->schoolHeading,
            'author_heading' => $this->authorHeading,
        ];
    }

    public function plainText(): string
    {
        return FieldValues::join([$this->schoolHeading, $this->authorHeading]);
    }
}
