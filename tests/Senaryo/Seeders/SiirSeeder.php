<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Publishing\ContentStatus;
use App\Models\Poem;
use App\Support\Media\MediaUploader;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `siir`: bir şiir ve (isteğe bağlı) listede onunla birlikte görünen yayında ikinci bir şiir. Parametreler:
 *   title   varsayılan "Gönül Bir Kapıya Varınca"
 *   body    varsayılan üç kıtalık metin (satır sonu mısra, boş satır kıta)
 *   status  published | draft (varsayılan published)
 *   audio   true ise örnek MP3 (database/seeders/Support/fixtures/sessiz.mp3) yüklenip bağlanır
 *   other   true ise yayında ikinci bir şiir de eklenir (varsayılan true)
 * Yanıt: veri.title, veri.path, veri.stanzas (kıtalar → mısralar), veri.other_title
 */
final class SiirSeeder extends ScenarioSeeder
{
    public const string BODY = "Bir kapıya baş koyan, her âsitânı gözlemez,\nAşk ile ahd eyleyen, her gülistânı özlemez.\n\n"
        ."Gönül bir kapıya varınca, gayrı kapı aramaz,\nHakk'ın nûru düşünce, karanlığa sığınmaz.\nSabır ile yoğrulur, sadâkatle yol alır.\n\n"
        .'Edeb ile susanlar, sırrı dilde saklamaz.';

    public function run(): void
    {
        $published = $this->string('status', 'published') === 'published';

        $poem = Poem::query()->create([
            'category' => PoemCategory::tryFrom($this->string('category', PoemCategory::Siir->value)) ?? PoemCategory::Siir,
            'title' => $this->string('title', 'Gönül Bir Kapıya Varınca'),
            'body' => $this->string('body', self::BODY),
            'signature' => "Aykut TOSUN\n01.11.2026",
            'status' => $published ? ContentStatus::Published : ContentStatus::Draft,
            'published_at' => $published ? Carbon::now()->subDay() : null,
        ]);

        if ($this->bool('audio', false)) {
            $audio = app(MediaUploader::class)->upload(FixtureMedia::path('sessiz.mp3'), 'gonul-bir-kapiya.mp3', ['title' => $poem->title.' – seslendirme'], MediaType::Audio);
            $poem->syncMedia(MediaRole::Audio, $audio);
        }

        if ($this->bool('other', true)) {
            $other = Poem::query()->create([
                'title' => 'Edeb Yâ Hû',
                'body' => "Ey tâlibim, edeb sana yol olsun,\nİkrârın dilinde değil, hâl olsun.",
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(2),
            ]);
            $this->remember('other_title', $other->title);
        }

        if ($this->bool('divan', false)) {
            Poem::query()->create([
                'category' => PoemCategory::Nutuk,
                'title' => 'İrfân Nutku',
                'body' => "Sözün özü hâl iledir,\nHakk yolu edeb iledir.",
                'signature' => "Aykut TOSUN\n02.11.2026",
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(2),
            ]);
            Poem::query()->create([
                'category' => PoemCategory::Hikmet,
                'title' => 'Gönül Hikmeti',
                'body' => "Hikmet arayan kalp susar,\nHakikat nûr ile doğar.",
                'signature' => "Aykut TOSUN\n03.11.2026",
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(3),
            ]);
        }

        if ($this->bool('divan_coklu', false)) {
            Poem::query()->create([
                'category' => PoemCategory::Nutuk,
                'title' => 'Edeb Nutku',
                'body' => "Edeb iledir erkân,\nHakk iledir her ân.",
                'signature' => "Aykut TOSUN\n01.11.2026",
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(4),
            ]);
            Poem::query()->create([
                'category' => PoemCategory::Hikmet,
                'title' => 'Sır Hikmeti',
                'body' => "Sır gönülde saklıdır,\nÂşık sözü haklıdır.",
                'signature' => "Aykut TOSUN\n30.10.2026",
                'status' => ContentStatus::Published,
                'published_at' => Carbon::now()->subDays(5),
            ]);
        }

        $this->remember('title', $poem->title);
        $this->remember('path', $poem->path());
        $this->remember('stanzas', $poem->poem()->stanzas);
    }
}
