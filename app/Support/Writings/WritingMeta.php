<?php

declare(strict_types=1);

namespace App\Support\Writings;

use App\Domain\Blocks\BlockText;
use App\Domain\Content\ContentType;
use App\Domain\Text\ExcerptGenerator;
use App\Models\Writing;
use App\Support\Site\PageMeta;
use App\Support\Site\SiteShell;
use App\Support\Site\StructuredData;
use Illuminate\Support\Collection;

/**
 * Yazılar sayfalarının <head> bilgileri ve JSON-LD'si; eski tools/build.js'teki "yazilar", liste
 * (CollectionPage + ItemList) ve okuma sayfası (Article) tanımlarıyla aynıdır. Adresler eğik çizgisizdir.
 */
final readonly class WritingMeta
{
    /** Eski sitenin sayfa açıklamaları (tools/build.js) ve "Yazılar" kartlarındaki konu satırları (assets/app.js). */
    public const array TEXTS = [
        'makale' => [
            'description' => 'Aykut Tosun’un İhlâs, affetmek, doğruluk, şükür ve gaflet üzerine makaleleri.',
            'topics' => 'İhlâs, affetmek, doğruluk, şükür, gaflet',
        ],
        'deneme' => [
            'description' => 'Aykut Tosun’un gönül yolculuğuna dair kısa tefekkür denemeleri.',
            'topics' => 'Gönül yolculuğundan kısa tefekkürler',
        ],
        'siir' => [
            'description' => 'Aykut Tosun’un aşk, hâl ve hakikat üzerine tasavvufî şiirleri, nutukları ve hikmetleri.',
            'topics' => 'Şiirler, Nutuklar ve Hikmetler Divânı',
        ],
        'basinda' => [
            'description' => 'Aykut Tosun’un dergi ve gazetelerde yayımlanan makale, deneme, şiir ve röportaj çalışmaları.',
            'topics' => 'Dergi ve gazetelerde yayımlanan çalışmalar',
        ],
    ];

    public const int DESCRIPTION_LENGTH = 158;

    public function __construct(
        private SiteShell $shell,
        private StructuredData $schema,
    ) {}

    public static function topics(ContentType $type): string
    {
        return self::TEXTS[$type->value]['topics'] ?? '';
    }

    public function hub(): PageMeta
    {
        return new PageMeta(
            title: 'Yazılar: Makaleler, Denemeler, Şiirler ve Basında Yayımlananlar | Aykut Tosun',
            description: 'Aykut Tosun’un kalbe, ahlâka ve tefekküre dair makaleleri, denemeleri, şiirleri ve basında yayımlanan çalışmaları.',
            titleIsFull: true,
            jsonLd: [$this->schema->breadcrumbs([['Yazılar', '/yazilar']])],
        );
    }

    /**
     * @param  Collection<int, Writing>|iterable<Writing>  $writings  liste sırasıyla
     */
    public function list(ContentType $type, iterable $writings): PageMeta
    {
        $items = [];
        $titles = [];
        $listPath = WritingCatalog::modelFor($type)::listPath();

        foreach ($writings as $writing) {
            $titles[] = $writing->title;
            $items[] = [
                '@type' => 'ListItem',
                'position' => count($items) + 1,
                'url' => $this->shell->canonicalUrl($writing->path()),
                'name' => $writing->title,
            ];
        }

        $description = self::TEXTS[$type->value]['description'] ?? '';

        if ($titles !== []) {
            $description .= ' '.implode(', ', array_slice($titles, 0, 5)).'…';
        }

        return new PageMeta(
            title: $type->pluralLabel(),
            description: $description,
            jsonLd: [
                [
                    '@type' => 'CollectionPage',
                    'name' => $type->pluralLabel(),
                    'url' => $this->shell->canonicalUrl($listPath),
                    'inLanguage' => 'tr-TR',
                    'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items],
                ],
                $this->schema->breadcrumbs([[$type->pluralLabel(), $listPath]]),
            ],
        );
    }

    public function reader(ContentType $type, Writing $writing, bool $preview = false): PageMeta
    {
        $description = trim((string) $writing->excerpt);
        $description = $description !== '' ? $description : ExcerptGenerator::generate(BlockText::prose($writing->body), self::DESCRIPTION_LENGTH);
        $url = $this->shell->canonicalUrl($writing->path());

        $article = array_filter([
            '@type' => 'Article',
            'headline' => $writing->title,
            'alternativeHeadline' => $writing->subtitle,
            'description' => $description,
            'author' => $this->schema->author(),
            'publisher' => ['@id' => $this->schema->personId(), '@type' => 'Person', 'name' => 'Aykut Tosun'],
            'inLanguage' => 'tr-TR',
            'image' => $this->shell->absoluteUrl($this->shell->setting(SiteShell::OG_IMAGE)),
            'wordCount' => $writing->wordCount(),
            'articleSection' => $type->pluralLabel(),
            'datePublished' => $writing->publicationDate(),
            'mainEntityOfPage' => $url,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return new PageMeta(
            title: $writing->title.' – '.$type->label(),
            description: $description,
            canonicalPath: $writing->path(),
            ogType: 'article',
            noindex: $preview,
            jsonLd: [
                $article,
                $this->schema->breadcrumbs([
                    [$type->pluralLabel(), WritingCatalog::modelFor($type)::listPath()],
                    [$writing->title, $writing->path()],
                ]),
            ],
        );
    }
}
