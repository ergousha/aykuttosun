<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Blocks\BlockType;
use App\Domain\Media\MediaRole;
use App\Domain\Pages\LegacyPages;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Publishing\ContentStatus;
use App\Models\Page;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sabit sayfalar (C7): sistem sayfaları (biyografi, Tefekkürîlik, iletişim, uygulama rehberi) her ortamda,
 * yayında olarak kurulur. Eski sitenin üç sayfası database/legacy/data.js ve eski HTML'den (LegacyPages,
 * docs/kararlar.md K-C7-08), Tefekkürîlik sayfası TefekkurilikPage::defaults()'tan (K-ED-07) gelir. Gerçek
 * site içeriğidir, sahte veri değildir. Yalnızca yerelde: örnek portre (FixtureMedia) ve bir örnek genel sayfa.
 *
 * Tekrar çalıştırılabilir: şablonun kaydı (çöp kutusu dahil) varsa ona hiç dokunmaz; editörün değişikliği
 * korunur, ikinci çalıştırma kopya üretmez.
 */
class PageSeeder extends Seeder
{
    public const string LEGACY_DATA = 'legacy/data.js';

    public const string SAMPLE_SLUG = 'sikca-sorulan-sorular';

    public function run(): void
    {
        $path = database_path(self::LEGACY_DATA);
        $legacy = LegacyPages::decode(is_file($path) ? (string) file_get_contents($path) : '');

        $systemPages = [
            ...LegacyPages::systemPages($legacy),
            PageTemplate::Tefekkurilik->value => TefekkurilikPage::defaults(),
        ];

        foreach ($systemPages as $template => $attributes) {
            $template = PageTemplate::from($template);

            if (Page::query()->withTrashed()->ofTemplate($template)->exists()) {
                continue;
            }

            $page = Page::query()->create([
                ...$attributes,
                'template' => $template,
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now(),
            ]);

            if ($template === PageTemplate::Biography && app()->environment('local')) {
                $page->syncMedia(MediaRole::Portrait, FixtureMedia::image(title: 'Örnek portre (yerel)', alt: 'Aykut Tosun'));
            }
        }

        $this->seedTefekkurilikSubPages();

        if (app()->environment('local')) {
            $this->seedSampleGeneralPage();
        }
    }

    private function seedTefekkurilikSubPages(): void
    {
        foreach (TefekkurilikPage::subPages() as $attributes) {
            if (Page::query()->withTrashed()->bySlug($attributes['slug'])->exists()) {
                continue;
            }

            Page::query()->create([
                ...$attributes,
                'template' => PageTemplate::TefekkurilikAlt,
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now(),
            ]);
        }
    }

    private function seedSampleGeneralPage(): void
    {
        if (Page::query()->withTrashed()->bySlug(self::SAMPLE_SLUG)->exists()) {
            return;
        }

        Page::query()->create([
            'template' => PageTemplate::General,
            'title' => 'Sıkça Sorulan Sorular',
            'slug' => self::SAMPLE_SLUG,
            'subtitle' => 'Sohbetler, etkinlikler ve site hakkında merak edilenler.',
            'status' => ContentStatus::Published,
            'published_at' => Carbon::now(),
            'body' => [
                ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => 'Sohbetlere nasıl katılabilirim?']],
                ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'Yüz yüze ve çevrim içi sohbetlerin takvimi **Etkinlikler** sayfasında duyurulur. Zoom ile yapılan derslere katılım talebi oluşturmanız yeterlidir.']],
                ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => 'Siteyi telefonuma uygulama olarak ekleyebilir miyim?']],
                ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'Evet. Mobil Uygulama sayfasındaki adımları izleyerek siteyi ana ekranınıza ekleyebilir, daha önce açtığınız yazıları internet olmadan da okuyabilirsiniz.']],
                ['type' => BlockType::Quote->value, 'data' => ['text' => 'İlim, kendinden var olana değil, kendini var edene götürür.', 'source' => 'Aykut Tosun']],
            ],
        ]);
    }
}
