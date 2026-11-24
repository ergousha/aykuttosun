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
    public function __construct(private Router $router) {}

    /**
     * @return array<string, string> rota adı → "ad (/yol)"
     */
    public function options(): array
    {
        $options = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! $this->isLinkable($route)) {
                continue;
            }

            $options[$name] = $name.' ('.'/'.ltrim($route->uri(), '/').')';
        }

        ksort($options);

        return $options;
    }

    private function isLinkable(Route $route): bool
    {
        return in_array('GET', $route->methods(), true)
            && in_array('site', $route->gatherMiddleware(), true)
            && $route->parameterNames() === []
            && ! str_starts_with($route->uri(), '_test');
    }
}
