<?php

declare(strict_types=1);

namespace App\Support\Press;

use App\Domain\Media\MediaRole;
use App\Domain\Press\PressMedium;
use App\Domain\Text\ExcerptGenerator;
use App\Models\PressPublication;
use App\Support\Site\PageMeta;
use App\Support\Site\SiteShell;
use App\Support\Site\StructuredData;
use Illuminate\Support\Collection;

/**
 * Basında Yayımlananlar sayfalarının <head> bilgileri ve JSON-LD düğümleri.
 */
final readonly class PressMeta
{
    public const int DESCRIPTION_LENGTH = 158;

    public function __construct(
        private SiteShell $shell,
        private StructuredData $schema,
    ) {}

    /**
     * @param  Collection<int, PressPublication>|iterable<PressPublication>  $publications
     */
    public function list(?PressMedium $medium, iterable $publications): PageMeta
    {
        $items = [];
        $titles = [];
        $path = $medium instanceof PressMedium ? $medium->listPath() : PressMedium::ALL_PATH;
        $heading = $medium instanceof PressMedium ? $medium->pluralLabel() : PressMedium::ALL_TITLE;

        foreach ($publications as $publication) {
            $titles[] = $publication->title;
            $items[] = [
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'url' => $this->shell->canonicalUrl($publication->path()),
                'name' => $publication->title,
            ];
        }

        $prefix = $medium instanceof PressMedium ? $medium->descriptionPrefix() : PressMedium::ALL_DESCRIPTION;
        $description = $titles === [] ? $prefix : $prefix.' '.implode(', ', array_slice($titles, 0, 5)).'…';

        $crumbs = $medium instanceof PressMedium
            ? [['Yazılar', '/yazilar'], [PressMedium::ALL_TITLE, PressMedium::ALL_PATH], [$medium->pluralLabel(), $path]]
            : [['Yazılar', '/yazilar'], [PressMedium::ALL_TITLE, $path]];

        $pageTitle = $medium instanceof PressMedium
            ? $medium->pluralLabel().' – '.PressMedium::ALL_TITLE
            : PressMedium::ALL_TITLE;

        return new PageMeta(
            title: $pageTitle,
            description: $description,
            canonicalPath: $path,
            jsonLd: [
                [
                    '@type' => 'CollectionPage',
                    'name' => $heading,
                    'url' => $this->shell->canonicalUrl($path),
                    'inLanguage' => 'tr-TR',
                    'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items],
                ],
                $this->schema->breadcrumbs($crumbs),
            ],
        );
    }

    public function show(PressPublication $publication, bool $preview = false): PageMeta
    {
        $description = ExcerptGenerator::generate($publication->summary(), self::DESCRIPTION_LENGTH);
        $url = $this->shell->canonicalUrl($publication->path());
        $coverUrl = $publication->firstMedia(MediaRole::Cover)?->url();
        $ogImage = $coverUrl ?? $this->shell->setting(SiteShell::OG_IMAGE);

        $article = array_filter([
            '@type' => $publication->medium === PressMedium::Newspaper ? 'NewsArticle' : 'Article',
            'headline' => $publication->title,
            'description' => $description,
            'author' => $this->schema->author(),
            'publisher' => [
                '@type' => 'Organization',
                'name' => $publication->publication_name,
            ],
            'inLanguage' => 'tr-TR',
            'image' => $this->shell->absoluteUrl($ogImage),
            'articleSection' => $publication->medium->pluralLabel(),
            'datePublished' => $publication->publicationDate(),
            'mainEntityOfPage' => $url,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return new PageMeta(
            title: $publication->title.' – '.$publication->publication_name,
            description: $description,
            canonicalPath: $publication->path(),
            ogType: 'article',
            image: $coverUrl,
            noindex: $preview,
            jsonLd: [
                $article,
                $this->schema->breadcrumbs([
                    ['Yazılar', '/yazilar'],
                    [PressMedium::ALL_TITLE, PressMedium::ALL_PATH],
                    [$publication->medium->pluralLabel(), $publication->medium->listPath()],
                    [$publication->title, $publication->path()],
                ]),
            ],
        );
    }
}
