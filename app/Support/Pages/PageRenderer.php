<?php

declare(strict_types=1);

namespace App\Support\Pages;

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\BlockText;
use App\Domain\Media\MediaRole;
use App\Domain\Pages\PageTemplate;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Text\ExcerptGenerator;
use App\Models\ContactChannel;
use App\Models\Media;
use App\Models\Page;
use App\Support\Site\LinkUrl;
use App\Support\Site\PageMeta;
use App\Support\Site\SiteShell;
use App\Support\Site\StructuredData;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sabit sayfanın ziyaretçi görünümü: şablonun Blade'i (resources/views/site/sayfalar/<şablon>), baş etiketleri
 * (PageMeta, eski tools/build.js ile aynı başlık/açıklama) ve JSON-LD (biyografide ProfilePage + Person,
 * iletişimde ContactPage, hepsinde yol izi). İletişim kanalları B3'ün contact_channels tablosundan okunur.
 *
 * Ana sayfa (C1) gibi başka modüller tam kişi düğümünü person() ile alabilir.
 */
final readonly class PageRenderer
{
    /** Eski tools/build.js PERSON.affiliation ve sameAs'taki kardeş site. */
    public const string SCHOOL_URL = 'https://www.tefekkurdenizi.com/';

    /** Açıklama uzunluğu (eski build.js clip()). */
    private const int DESCRIPTION_LENGTH = 158;

    public function __construct(
        private SiteShell $shell,
        private StructuredData $schema,
    ) {}

    public function view(Page $page, bool $preview = false): View
    {
        $data = match ($page->template) {
            PageTemplate::Biography => $this->biographyData($page),
            PageTemplate::Contact => ['columns' => $this->contactColumns()],
            PageTemplate::AppGuide => [],
            PageTemplate::Tefekkurilik, PageTemplate::TefekkurilikAlt => [
                'body' => new BlockRenderer()->render($page->body),
                'tabs' => $this->tefekkurilikTabs($page, $preview),
            ],
            PageTemplate::General => ['body' => new BlockRenderer()->render($page->body)],
        };

        $view = match ($page->template) {
            PageTemplate::Biography => 'site.sayfalar.biyografi',
            PageTemplate::Tefekkurilik, PageTemplate::TefekkurilikAlt => 'site.sayfalar.tefekkurilik',
            PageTemplate::Contact => 'site.sayfalar.iletisim',
            PageTemplate::AppGuide => 'site.sayfalar.uygulama',
            PageTemplate::General => 'site.sayfalar.genel',
        };

        $crumbs = $page->template === PageTemplate::TefekkurilikAlt
            ? [['Ana Sayfa', '/'], ['Tefekkürîlik', '/tefekkurilik'], [$page->navLabel(), null]]
            : [['Ana Sayfa', '/'], [$page->navLabel(), null]];

        return view($view, [
            'page' => $page,
            'meta' => $this->meta($page, $preview, $data['portrait'] ?? null),
            'crumbs' => $crumbs,
            ...$data,
        ]);
    }

    public function meta(Page $page, bool $preview = false, ?Media $portrait = null): PageMeta
    {
        $metaTitle = trim((string) $page->meta_title);

        return new PageMeta(
            title: $metaTitle !== '' ? $metaTitle : $page->title,
            description: $this->description($page),
            canonicalPath: $page->path(),
            ogType: $page->template === PageTemplate::Biography ? 'profile' : 'website',
            image: $portrait?->url(),
            noindex: $preview,
            jsonLd: $this->jsonLd($page, $portrait),
        );
    }

    /**
     * Tam kişi düğümü (schema.org Person, eski build.js PERSON): biyografi sayfasının unvan satırı, giriş
     * paragrafı, uzmanlık alanları ve portresi; sameAs Aykut Tosun sütunundaki web adresleri.
     *
     * @return array<string, mixed>
     */
    public function person(?Page $biography = null, ?Media $portrait = null): array
    {
        $biography ??= Page::ofTemplate(PageTemplate::Biography)->visible()->with('media.variants')->first();
        $portrait ??= $biography?->firstMedia(MediaRole::Portrait);
        $fields = $biography?->biography();

        $node = [
            ...$this->schema->author(),
            'image' => $portrait instanceof Media ? $this->shell->absoluteUrl((string) $portrait->url()) : null,
            'jobTitle' => $biography instanceof Page ? str_replace(' · ', ', ', trim((string) $biography->subtitle)) : null,
            'description' => $fields?->lead,
            'knowsAbout' => $fields?->knowsAbout,
            'sameAs' => [...$this->authorProfiles(), self::SCHOOL_URL],
            'affiliation' => ['@type' => 'EducationalOrganization', 'name' => ContactGroup::School->getLabel(), 'url' => self::SCHOOL_URL],
        ];

        return array_filter($node, static fn (mixed $value): bool => ! in_array($value, [null, '', []], true));
    }

    /**
     * @return array{portrait: Media|null, links: array<string, ContactChannel>}
     */
    private function biographyData(Page $page): array
    {
        $links = [];

        foreach ($this->channels(ContactGroup::Author) as $channel) {
            if (in_array($channel->type, [ContactChannelType::YouTube, ContactChannelType::Instagram], true)) {
                $links[$channel->type->value] ??= $channel;
            }
        }

        $portrait = $page->firstMedia(MediaRole::Portrait);

        return [
            'portrait' => $portrait instanceof Media && $portrait->isImage() ? $portrait : null,
            'links' => array_filter([
                ContactChannelType::YouTube->value => $links[ContactChannelType::YouTube->value] ?? null,
                ContactChannelType::Instagram->value => $links[ContactChannelType::Instagram->value] ?? null,
            ]),
        ];
    }

    /**
     * @return array<string, Collection<int, ContactChannel>>
     */
    private function contactColumns(): array
    {
        return [
            ContactGroup::School->value => $this->channels(ContactGroup::School),
            ContactGroup::Author->value => $this->channels(ContactGroup::Author),
        ];
    }

    /**
     * Sütunun etkin kanalları (sırasıyla); adresi güvenli olmayan veya türetilemeyen kanal çizilmez (LinkUrl).
     *
     * @return Collection<int, ContactChannel>
     */
    private function channels(ContactGroup $group): Collection
    {
        return ContactChannel::query()->active()->inGroup($group)->ordered()->get()
            ->filter(static fn (ContactChannel $channel): bool => LinkUrl::isSafe($channel->href()))
            ->values();
    }

    /**
     * Aykut Tosun sütunundaki web profilleri (e-posta, telefon, WhatsApp hariç).
     *
     * @return list<string>
     */
    private function authorProfiles(): array
    {
        $profiles = [];

        foreach ($this->channels(ContactGroup::Author) as $channel) {
            $href = (string) $channel->href();

            if ($channel->type !== ContactChannelType::WhatsApp && preg_match('#^https?://#i', $href) === 1) {
                $profiles[] = $href;
            }
        }

        return array_values(array_unique($profiles));
    }

    private function description(Page $page): ?string
    {
        $description = trim((string) $page->meta_description);

        if ($description !== '') {
            return $description;
        }

        $source = match ($page->template) {
            PageTemplate::Biography => $page->biography()->lead,
            default => trim((string) $page->subtitle),
        };

        if ($source === '' && $page->template->hasBody()) {
            $source = BlockText::plain($page->body);
        }

        return $source !== '' ? ExcerptGenerator::generate($source, self::DESCRIPTION_LENGTH) : null;
    }

    /**
     * Tefekkürîlik bölümünün görünür sekmeleri (tek hafif sorgu). Önizlemede taslak/zamanlanmış alt sekme
     * kendi sırasında görünür ki sekme çubuğundaki yeri ve etkin hâli denetlenebilsin.
     *
     * @return Collection<int, Page>
     */
    private function tefekkurilikTabs(Page $page, bool $preview): Collection
    {
        $tabs = Page::query()
            ->tefekkurilikTabs()
            ->visible()
            ->get(['id', 'template', 'title', 'nav_label', 'slug', 'sort_order']);

        if ($preview && ! $tabs->contains(static fn (Page $tab): bool => $tab->is($page))) {
            $tabs = $tabs->push($page)->sort(static function (Page $left, Page $right): int {
                $leftRoot = $left->template === PageTemplate::Tefekkurilik ? 0 : 1;
                $rightRoot = $right->template === PageTemplate::Tefekkurilik ? 0 : 1;

                return [$leftRoot, $left->sort_order, $left->id] <=> [$rightRoot, $right->sort_order, $right->id];
            })->values();
        }

        return $tabs;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function jsonLd(Page $page, ?Media $portrait): array
    {
        $url = $this->shell->canonicalUrl($page->path());
        $nodes = match ($page->template) {
            PageTemplate::Biography => [[
                '@type' => 'ProfilePage',
                'url' => $url,
                'inLanguage' => 'tr-TR',
                'mainEntity' => $this->person($page, $portrait),
            ]],
            PageTemplate::Tefekkurilik => [[
                '@type' => 'AboutPage',
                'url' => $url,
                'inLanguage' => 'tr-TR',
                'name' => $page->title,
                'about' => [
                    '@type' => 'EducationalOrganization',
                    'name' => ContactGroup::School->getLabel(),
                    'url' => $url,
                    'founder' => ['@id' => $this->schema->personId()],
                ],
            ]],
            PageTemplate::TefekkurilikAlt => [[
                '@type' => 'AboutPage',
                'url' => $url,
                'inLanguage' => 'tr-TR',
                'name' => $page->title,
                'isPartOf' => [
                    '@type' => 'WebPage',
                    'url' => $this->shell->canonicalUrl('/tefekkurilik'),
                ],
            ]],
            PageTemplate::Contact => [[
                '@type' => 'ContactPage',
                'url' => $url,
                'about' => ['@id' => $this->schema->personId()],
            ]],
            PageTemplate::AppGuide, PageTemplate::General => [],
        };

        $breadcrumbs = $page->template === PageTemplate::TefekkurilikAlt
            ? [['Tefekkürîlik', '/tefekkurilik'], [$page->navLabel(), $page->path()]]
            : [[$page->navLabel(), $page->path()]];

        return [...$nodes, $this->schema->breadcrumbs($breadcrumbs)];
    }
}
