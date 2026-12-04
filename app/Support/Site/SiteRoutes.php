<?php

declare(strict_types=1);

namespace App\Support\Site;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * Menüde seçilebilecek site sayfaları: "site" grubundaki, parametresiz, adlandırılmış GET rotaları.
 */
final readonly class SiteRoutes
{
    /** "web" grubunda olup site menüsünden doğrudan bağlanabilen sayfalar (#65). */
    public const array LINKABLE_WEB_ROUTES = [
        'site.etkinlikler.tevhidhane',
    ];

    public function __construct(private Router $router) {}

    /**
     * @return array<string, string> rota adı → "ad (/yol)"
     */
    public function options(): array
    {
        $options = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! $this->isLinkable($route, $name)) {
                continue;
            }

            $options[$name] = $name.' ('.'/'.ltrim($route->uri(), '/').')';
        }

        ksort($options);

        return $options;
    }

    private function isLinkable(Route $route, string $name): bool
    {
        $allowedGroup = in_array('site', $route->gatherMiddleware(), true)
            || in_array($name, self::LINKABLE_WEB_ROUTES, true);

        return in_array('GET', $route->methods(), true)
            && $allowedGroup
            && $route->parameterNames() === []
            && ! str_starts_with($route->uri(), '_test');
    }
}
