<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Blocks\BlockType;
use App\Domain\Pages\LegacyPages;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Publishing\ContentStatus;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Sayfa fabrikası (testler ve senaryo tohumları). Varsayılan: taslak genel sayfa. Sistem sayfaları eski sitenin
 * metniyle gelir (LegacyPages); biyografi metni testte kısa tutulur.
 *
 *     Page::factory()->published()->create(['title' => 'Hakkımızda'])
 *     Page::factory()->system(PageTemplate::Contact)->published()->create()
 *
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    #[\Override]
    protected $model = Page::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'template' => PageTemplate::General,
            'title' => 'Hakkımızda',
            'subtitle' => 'Tefekkür Denizi İrfan Okulu’nun hikâyesi.',
            'body' => [
                ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'İrfan yolculuğu **tefekkür** ile başlar.']],
            ],
        ];
    }

    public function published(?Carbon $at = null): static
    {
        return $this->state(fn (): array => [
            'status' => ContentStatus::Published,
            'published_at' => $at ?? Carbon::now()->subMinute(),
        ]);
    }

    public function system(PageTemplate $template): static
    {
        return $this->state(function () use ($template): array {
            $attributes = match ($template) {
                PageTemplate::Biography => LegacyPages::biography([
                    'bio' => ['Aykut Tosun, eğitimci ve neyzendir.', 'Ney ve müzik terapi eğitimi vermiştir.'],
                    'bioAyet' => ['metin' => '“De ki: Hiç bilenlerle bilmeyenler bir olur mu?”', 'kaynak' => 'Zümer Sûresi, 39/9', 'son' => 'Bilgi hikmete dönüşmelidir.'],
                ]),
                PageTemplate::Tefekkurilik => TefekkurilikPage::defaults(),
                PageTemplate::TefekkurilikAlt => [
                    'title' => 'Tefekkürîlik Alt Sekmesi',
                    'subtitle' => null,
                    'body' => [
                        ['type' => BlockType::Paragraph->value, 'data' => ['text' => 'Tefekkürîlik alt sekme içeriği.']],
                    ],
                ],
                PageTemplate::Contact => LegacyPages::contact(),
                PageTemplate::AppGuide => LegacyPages::appGuide(),
                PageTemplate::General => [],
            };

            return ['body' => null, ...$attributes, 'template' => $template];
        });
    }
}
