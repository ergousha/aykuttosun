<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Domain\Site\SiteIcon;

/**
 * Şablona verilen menü öğesi (App\Support\Site\SiteNavigation üretir). href null ise grup başlığıdır.
 */
final readonly class NavItem
{
    /**
     * @param  list<NavItem>  $children
     */
    public function __construct(
        public string $label,
        public ?string $href,
        public bool $active = false,
        public bool $current = false,
        public bool $newTab = false,
        public ?SiteIcon $icon = null,
        public array $children = [],
    ) {}

    public function isGroup(): bool
    {
        return $this->href === null;
    }

    public function isExternal(): bool
    {
        return $this->href !== null && ! LinkUrl::isInternal($this->href);
    }
}
