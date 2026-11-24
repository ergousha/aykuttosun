<?php

declare(strict_types=1);

namespace App\Support\Site;

use JsonException;

/**
 * JSON-LD (schema.org) düğümleri ve güvenli çıktı. Düğümler PageMeta::$jsonLd'ye verilir; düzen bunları tek bir
 * {"@context", "@graph"} betiğinde yazar.
 */
final readonly class StructuredData
{
    public function __construct(private SiteShell $shell) {}

    /**
     * @param  list<array{0: string, 1: string}>  $crumbs  [ad, yol] çiftleri; "Ana Sayfa" başa eklenir
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $crumbs): array
    {
        $items = [];

        foreach ([['Ana Sayfa', '/'], ...$crumbs] as $position => [$name, $path]) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position + 1,
                'name' => $name,
                'item' => $this->shell->canonicalUrl($path),
            ];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    public function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => $this->shell->baseUrl().'/#website',
            'name' => $this->shell->siteName(),
            'url' => $this->shell->baseUrl().'/',
            'inLanguage' => 'tr-TR',
            'publisher' => ['@id' => $this->personId()],
        ];
    }

    /**
     * Yazar düğümüne başvuru (Article.author vb.). Tam kişi düğümü biyografi modülündedir.
     *
     * @return array<string, mixed>
     */
    public function author(): array
    {
        return [
            '@type' => 'Person',
            '@id' => $this->personId(),
            'name' => 'Aykut Tosun',
            'url' => $this->shell->canonicalUrl('/aykut-tosun'),
        ];
    }

    public function personId(): string
    {
        return $this->shell->baseUrl().'/#aykut-tosun';
    }

    /**
     * <script type="application/ld+json"> içeriği. "<", ">" ve "&" kaçışlanır: metin betikten çıkamaz.
     *
     * @param  list<array<string, mixed>>  $graph
     *
     * @throws JsonException
     */
    public static function encode(array $graph): string
    {
        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP,
        );
    }
}
