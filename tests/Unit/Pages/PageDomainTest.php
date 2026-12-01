<?php

declare(strict_types=1);

use App\Domain\Pages\AppGuideFields;
use App\Domain\Pages\AppGuidePlatform;
use App\Domain\Pages\BiographyFields;
use App\Domain\Pages\ContactFields;
use App\Domain\Pages\FieldValues;
use App\Domain\Pages\LegacyPages;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\StepMarkup;
use App\Domain\Pages\SystemPageProtected;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Site\ContactGroup;
use App\Domain\Site\SiteIcon;

function legacySiteData(): array
{
    return LegacyPages::decode((string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/data.js'));
}

test('şablonlar: sistem sayfaları sabit adreslerinde, genel sayfalar /sayfa/, Tefekkürîlik alt sekmeleri /tefekkurilik/ önekinde', function (): void {
    expect(PageTemplate::Biography->path('ne-olursa'))->toBe('/aykut-tosun')
        ->and(PageTemplate::Tefekkurilik->path('ne-olursa'))->toBe('/tefekkurilik')
        ->and(PageTemplate::TefekkurilikAlt->path('sembol'))->toBe('/tefekkurilik/sembol')
        ->and(PageTemplate::Contact->path(''))->toBe('/iletisim')
        ->and(PageTemplate::AppGuide->path(''))->toBe('/uygulama')
        ->and(PageTemplate::General->path('sss'))->toBe('/sayfa/sss')
        ->and(PageTemplate::systemCases())->toBe([PageTemplate::Biography, PageTemplate::Tefekkurilik, PageTemplate::Contact, PageTemplate::AppGuide])
        ->and(PageTemplate::creatableCases())->toBe([PageTemplate::General, PageTemplate::TefekkurilikAlt])
        ->and(PageTemplate::reservedSlugs())->toBe(['aykut-tosun', 'tefekkurilik', 'iletisim', 'uygulama'])
        ->and(PageTemplate::Tefekkurilik->isSystem())->toBeTrue()
        ->and(PageTemplate::TefekkurilikAlt->isSystem())->toBeFalse()
        ->and(PageTemplate::TefekkurilikAlt->systemSlug())->toBeNull()
        ->and(PageTemplate::Tefekkurilik->isTefekkurilikSection())->toBeTrue()
        ->and(PageTemplate::TefekkurilikAlt->isTefekkurilikSection())->toBeTrue()
        ->and(PageTemplate::General->isTefekkurilikSection())->toBeFalse()
        ->and(PageTemplate::General->isSystem())->toBeFalse()
        ->and(PageTemplate::General->systemSlug())->toBeNull()
        ->and(array_map(static fn (PageTemplate $t): bool => $t->supportsAudio(), PageTemplate::cases()))->toBe([true, true, true, false, false, true])
        ->and(array_map(static fn (PageTemplate $t): bool => $t->hasBody(), PageTemplate::cases()))->toBe([false, true, true, false, false, true])
        ->and(array_map(static fn (PageTemplate $t): string => $t->routeName(), PageTemplate::cases()))->toBe(['site.biyografi', 'site.tefekkurilik', 'site.tefekkurilik.alt', 'site.iletisim', 'site.uygulama', 'site.sayfa'])
        ->and(array_map(static fn (PageTemplate $t): string => $t->getLabel(), PageTemplate::cases()))->toBe(['Biyografi', 'Tefekkürîlik', 'Tefekkürîlik alt sekmesi', 'İletişim', 'Uygulama rehberi', 'Genel sayfa'])
        ->and(PageTemplate::Biography->fields([]))->toBeInstanceOf(BiographyFields::class)
        ->and(PageTemplate::Tefekkurilik->fields([]))->toBeNull()
        ->and(PageTemplate::TefekkurilikAlt->fields([]))->toBeNull()
        ->and(PageTemplate::Contact->fields([]))->toBeInstanceOf(ContactFields::class)
        ->and(PageTemplate::AppGuide->fields([]))->toBeInstanceOf(AppGuideFields::class)
        ->and(PageTemplate::General->fields([]))->toBeNull()
        ->and(SystemPageProtected::deletion(PageTemplate::Contact)->getMessage())->toBe('“İletişim” bir sistem sayfasıdır ve silinemez.')
        ->and(SystemPageProtected::deletion(PageTemplate::Tefekkurilik)->getMessage())->toBe('“Tefekkürîlik” bir sistem sayfasıdır ve silinemez.');
});

test('Tefekkürîlik kök ve alt sekme varsayılan içerikleri eksiksiz tanımlıdır', function (): void {
    $defaults = TefekkurilikPage::defaults();
    $subPages = TefekkurilikPage::subPages();
    $legacyHeadings = array_values(array_filter(TefekkurilikPage::legacyBody(), static fn (array $b): bool => $b['type'] === 'heading'));

    expect($defaults['title'])->toBe('Tefekkürîlik')
        ->and($defaults['nav_label'])->toBe('Tefekkürîlik')
        ->and($defaults['fields'])->toBeNull()
        ->and($defaults['body'])->toHaveCount(3)
        ->and((string) $defaults['body'][0]['data']['text'])->toStartWith('Tefekkürîlik, Aykut Tosun’un')
        ->and((string) $defaults['body'][2]['data']['text'])->toEndWith('ihlâsla yerine getirmeyi de nasip eylesin.')
        ->and($subPages)->toHaveCount(2)
        ->and($subPages[0]['slug'])->toBe(TefekkurilikPage::SYMBOL_SLUG)
        ->and($subPages[0]['title'])->toBe('Tefekkürîliğin Sembolü')
        ->and($subPages[0]['body'])->toBe([])
        ->and($subPages[0]['sort_order'])->toBe(10)
        ->and($subPages[1]['slug'])->toBe(TefekkurilikPage::SCHOOL_SLUG)
        ->and($subPages[1]['title'])->toBe('Tefekkür Denizi İrfân Okulu')
        ->and($subPages[1]['body'])->toHaveCount(3)
        ->and((string) $subPages[1]['body'][0]['data']['text'])->toStartWith('Tefekkür Denizi İrfan Okulu, Aykut Tosun’un')
        ->and($subPages[1]['sort_order'])->toBe(20)
        ->and(array_map(static fn (array $b): string => (string) $b['data']['text'], $legacyHeadings))->toBe(['Okulumuz', 'Tefekkürîlik']);
});

test('adım biçimi: kalın, tuş ve simgeli tuş; geri kalan her şey kaçışlanır', function (): void {
    expect(StepMarkup::render('Bu sayfayı **Safari** ile açın.'))->toBe('Bu sayfayı <b>Safari</b> ile açın.')
        ->and(StepMarkup::render('[[Uygulamayı yükle]] ya da [[Ana ekrana ekle]]'))
        ->toBe('<span class="kbd">Uygulamayı yükle</span> ya da <span class="kbd">Ana ekrana ekle</span>')
        ->and(StepMarkup::render('Alttaki [[{ios-share}Paylaş]] düğmesi'))
        ->toBe('Alttaki <span class="kbd">'.SiteIcon::IosShare->svg().'Paylaş</span> düğmesi')
        ->and(StepMarkup::render('[[{dots}]]'))->toBe('<span class="kbd">'.SiteIcon::Dots->svg().'</span>')
        ->and(StepMarkup::render('[[{yok-boyle}Tuş]]'))->toBe('<span class="kbd">{yok-boyle}Tuş</span>')
        ->and(StepMarkup::render('<script>alert(1)</script> **<img src=x onerror=a()>** [["><svg onload=b()>]]'))
        ->toBe('&lt;script&gt;alert(1)&lt;/script&gt; <b>&lt;img src=x onerror=a()&gt;</b> <span class="kbd">&quot;&gt;&lt;svg onload=b()&gt;</span>')
        ->and(StepMarkup::plain('Alttaki [[{ios-share}Paylaş]] ve **Ekle** ile [[Tamam]]'))->toBe('Alttaki Paylaş ve Ekle ile Tamam');
})->group('TG-SEC-08');

test('alan değerleri hoşgörülü okunur ve kırpılmış, boşları atılmış biçimde yazılır', function (): void {
    $bio = BiographyFields::fromArray([
        'tags' => [' Ney ', '', 'Tasavvuf', ['x' => 'İç içe'], null],
        'lead' => '  Giriş  ',
        'paragraphs' => ['a1b2' => ['text' => 'Birinci'], 'c3' => '  ', 'd4' => 'İkinci'],
        'quote_text' => 'Âyet',
        'quote_source' => 7,
        'knows_about' => 'dizi değil',
    ]);

    expect($bio->toArray())->toBe([
        'tags' => ['Ney', 'Tasavvuf', 'İç içe'],
        'lead' => 'Giriş',
        'paragraphs' => ['Birinci', 'İkinci'],
        'quote_text' => 'Âyet',
        'quote_source' => '7',
        'quote_closing' => '',
        'knows_about' => [],
    ])->and($bio->hasQuote())->toBeTrue()
        ->and(new BiographyFields()->hasQuote())->toBeFalse()
        ->and($bio->plainText())->toBe("Ney\nTasavvuf\nİç içe\nGiriş\nBirinci\nİkinci\nÂyet\n7")
        ->and(FieldValues::map(['a' => 'x'], 'a'))->toBe([]);

    $contact = ContactFields::fromArray(['school_heading' => ' Okul ', 'author_heading' => '']);

    expect($contact->heading(ContactGroup::School))->toBe('Okul')
        ->and($contact->heading(ContactGroup::Author))->toBe('Aykut Tosun')
        ->and($contact->toArray())->toBe(['school_heading' => 'Okul', 'author_heading' => ''])
        ->and($contact->plainText())->toBe('Okul')
        ->and(ContactFields::legacy()->toArray())->toBe(['school_heading' => 'Tefekkür Denizi İrfan Okulu', 'author_heading' => 'Aykut Tosun']);
});

test('uygulama rehberi: üç platform sabit sırada; eksik platform boş gelir', function (): void {
    $guide = AppGuideFields::fromArray([
        'install_title' => 'Yükle',
        'platforms' => [
            'desktop' => ['tab' => 'PC', 'heading' => 'Bilgisayar', 'steps' => ['x' => ['text' => 'Adım **bir**']]],
            'windows-phone' => ['tab' => 'Yok sayılır'],
        ],
        'share_label' => 'Paylaş',
    ]);

    expect(array_keys($guide->platforms))->toBe(['ios', 'android', 'desktop'])
        ->and($guide->platforms['ios'])->toEqual(new AppGuidePlatform('ios'))
        ->and($guide->platforms['desktop']->toArray())->toBe(['tab' => 'PC', 'heading' => 'Bilgisayar', 'steps' => ['Adım **bir**']])
        ->and($guide->toArray()['platforms'])->toHaveKeys(['ios', 'android', 'desktop'])
        ->and($guide->toArray()['platforms'])->not->toHaveKey('windows-phone')
        ->and($guide->plainText())->toBe("Yükle\nPC\nBilgisayar\nAdım bir\nPaylaş")
        ->and(AppGuideFields::fromArray(AppGuideFields::legacy()->toArray()))->toEqual(AppGuideFields::legacy());
});

test('eski sitenin verisi kayıpsız eşlenir: biyografi data.js\'ten, iletişim ve rehber eski HTML\'den', function (): void {
    $siteData = legacySiteData();
    $pages = LegacyPages::systemPages($siteData);
    $bio = BiographyFields::fromArray($pages['biyografi']['fields']);

    expect(array_keys($pages))->toBe(['biyografi', 'iletisim', 'uygulama'])
        ->and($bio->lead)->toBe($siteData['bio'][0])
        ->and($bio->paragraphs)->toBe(array_slice($siteData['bio'], 1))
        ->and(count($bio->paragraphs))->toBe(8)
        ->and($bio->quoteText)->toBe($siteData['bioAyet']['metin'])
        ->and($bio->quoteSource)->toBe('Zümer Sûresi, 39/9')
        ->and($bio->quoteClosing)->toBe($siteData['bioAyet']['son'])
        ->and($bio->tags)->toBe(['Ney', 'Müzik Terapi', 'Tasavvuf', 'Mesnevî', 'Eğitim'])
        ->and($bio->knowsAbout)->toBe(LegacyPages::KNOWS_ABOUT)
        ->and($pages['biyografi']['subtitle'])->toBe('Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf')
        ->and($pages['biyografi']['meta_title'])->toBe('Aykut Tosun Kimdir? Biyografi')
        ->and($pages['iletisim']['subtitle'])->toBe('Sorularınız, etkinlik ve kayıt bilgileri için bize ulaşın.')
        ->and($pages['uygulama']['nav_label'])->toBe('Mobil Uygulama')
        ->and(AppGuideFields::fromArray($pages['uygulama']['fields'])->platforms['android']->steps)->toHaveCount(5);
});

test('data.js çözülemezse boş dizi; biyografi alanları boş kalır', function (string $source): void {
    expect(LegacyPages::decode($source))->toBe([])
        ->and(BiographyFields::fromArray(LegacyPages::biography([])['fields'])->lead)->toBe('');
})->with(['', 'window.TD = ;', '} ters {', 'window.TD = {bozuk: json};']);

test('eski uygulama sayfasının adım işaretlemesi birebir üretilir', function (): void {
    $legacy = AppGuideFields::legacy()->platforms;

    expect(StepMarkup::render($legacy['ios']->steps[1]))
        ->toBe('Alttaki <span class="kbd">'.SiteIcon::IosShare->svg().'Paylaş</span> düğmesine dokunun.')
        ->and(StepMarkup::render($legacy['android']->steps[1]))->toBe('Yukarıda <b>“Uygulamayı Yükle”</b> düğmesi görünüyorsa dokunun — işlem tamam.')
        ->and(StepMarkup::render($legacy['android']->steps[3]))->toBe('<span class="kbd">Uygulamayı yükle</span> ya da <span class="kbd">Ana ekrana ekle</span> seçeneğini seçin ve onaylayın.')
        ->and(StepMarkup::render($legacy['desktop']->steps[1]))->toBe('Ya da menüden <b>Uygulamaları yönet → Bu siteyi uygulama olarak yükle</b>’yi seçin.');
});
