<?php

declare(strict_types=1);

use App\Domain\WhatsApp\FilledTemplate;
use App\Domain\WhatsApp\InvalidTemplate;
use App\Domain\WhatsApp\TemplateMessage;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\TemplateVariable;

/*
| Şablon doldurucu (TG §9.3 WhatsApp unit testi; TG-APP-17, İG §4.7.4): her alıcı kendi adı, etkinlik adı, tarih,
| saat ve Zoom bağlantısıyla; Meta parametre kuralları (satır sonu/sekme yok, boş parametre yok).
*/

function zoomTemplate(): TemplateMessage
{
    return new TemplateMessage(
        'zoom_baglantisi',
        'tr',
        TemplateType::ZoomLink->suggestedVariables(),
        "Merhaba {{1}}, {{2}} için katılım talebiniz onaylandı.\nTarih: {{3}}, saat: {{4}}\nZoom: {{5}}\nŞifre: {{6}}\nNot: {{7}}",
    );
}

/**
 * @return array<string, string|null>
 */
function ayseValues(): array
{
    return [
        'participant_name' => 'Ayşe Yılmaz',
        'event_title' => 'Kelâm-ı Kadîm Dersi',
        'event_date' => '2 Aralık 2026 Çarşamba',
        'event_time' => '21:00–22:30',
        'zoom_url' => 'https://us02web.zoom.us/j/81234567890?pwd=Sahte',
        'zoom_passcode' => 'irfan2026',
        'joining_note' => "Derse 5 dakika önce\n\tkatılınız.",
    ];
}

test('Graph API şablon yükü alıcının kendi değerleriyle, sırasıyla üretilir', function (): void {
    $payload = zoomTemplate()->fill(ayseValues())->payload('905550000001', 'delivery:42');

    expect($payload)->toBe([
        'messaging_product' => 'whatsapp',
        'recipient_type' => 'individual',
        'to' => '905550000001',
        'type' => 'template',
        'template' => [
            'name' => 'zoom_baglantisi',
            'language' => ['code' => 'tr'],
            'components' => [[
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => 'Ayşe Yılmaz'],
                    ['type' => 'text', 'text' => 'Kelâm-ı Kadîm Dersi'],
                    ['type' => 'text', 'text' => '2 Aralık 2026 Çarşamba'],
                    ['type' => 'text', 'text' => '21:00–22:30'],
                    ['type' => 'text', 'text' => 'https://us02web.zoom.us/j/81234567890?pwd=Sahte'],
                    ['type' => 'text', 'text' => 'irfan2026'],
                    ['type' => 'text', 'text' => 'Derse 5 dakika önce katılınız.'],
                ],
            ]],
        ],
        'biz_opaque_callback_data' => 'delivery:42',
    ]);
})->group('TG-APP-17');

test('önizleme yer tutucuları değerlerle değiştirir', function (): void {
    $preview = zoomTemplate()->fill(ayseValues())->preview();

    expect($preview)->toContain('Merhaba Ayşe Yılmaz, Kelâm-ı Kadîm Dersi için')
        ->toContain('Tarih: 2 Aralık 2026 Çarşamba, saat: 21:00–22:30')
        ->toContain('Zoom: https://us02web.zoom.us/j/81234567890?pwd=Sahte')
        ->toContain('Şifre: irfan2026');
})->group('TG-APP-17');

test('isteğe bağlı değer yoksa "—" yazılır, zorunlu değer yoksa şablon doldurulmaz', function (): void {
    $values = ayseValues();
    unset($values['zoom_passcode']);
    $values['joining_note'] = '   ';

    $filled = zoomTemplate()->fill($values);

    expect($filled->parameters[5])->toBe(TemplateVariable::EMPTY_VALUE)
        ->and($filled->parameters[6])->toBe(TemplateVariable::EMPTY_VALUE);

    $values['zoom_url'] = null;

    expect(fn (): FilledTemplate => zoomTemplate()->fill($values))->toThrow(InvalidTemplate::class, 'Zoom katılım bağlantısı');
})->group('TG-APP-17');

test('parametre Meta kuralına göre temizlenir: satır sonu, sekme ve uzun boşluk tek boşluk; çok uzun metin kısalır', function (): void {
    expect(TemplateMessage::clean("  a\n\nb\t\tc     d  "))->toBe('a b c d')
        ->and(mb_strlen(TemplateMessage::clean(str_repeat('ş', 2000))))->toBe(TemplateMessage::MAX_PARAMETER_LENGTH)
        ->and(TemplateMessage::clean(str_repeat('ş', 2000)))->toEndWith('…');
})->group('TG-APP-17');

test('parametresiz şablonda bileşen yoktur; gövde bilinmiyorsa önizleme değerleri listeler', function (): void {
    $plain = new TemplateMessage('selam', 'tr', []);

    expect($plain->fill([])->payload('905550000001'))->not->toHaveKey('template.components')
        ->and($plain->fill([])->payload('905550000001')['template'])->not->toHaveKey('components')
        ->and($plain->fill([])->payload('905550000001'))->not->toHaveKey('biz_opaque_callback_data')
        ->and(new TemplateMessage('x', 'tr', [TemplateVariable::ParticipantName])->fill(['participant_name' => 'Ali'])->preview())->toBe('{{1}} Ali');
})->group('TG-APP-17');

test('yer tutucu denetimi: ardışık ve değişken sayısıyla eşit olmalı', function (?string $body, int $count, ?string $problem): void {
    expect(TemplateMessage::mismatch($body, $count))->toBe($problem);
})->with([
    'uyumlu' => ['Merhaba {{1}}, {{2}}', 2, null],
    'tekrar eden aynı numara' => ['{{1}} ve yine {{1}}', 1, null],
    'boşluklu' => ['{{ 1 }}', 1, null],
    'eksik değişken' => ['{{1}} {{2}} {{3}}', 2, 'Metinde 3 yer tutucu var, 2 değişken seçildi.'],
    'atlanan numara' => ['{{1}} {{3}}', 2, 'Yer tutucular {{1}}\'den başlayıp ardışık olmalıdır.'],
    'gövdesiz' => [null, 0, null],
])->group('TG-APP-17');

test('örnek değerlerle doldurma her değişkene örnek verir; gizli değişkenler işaretlidir', function (): void {
    $sample = zoomTemplate()->sample();

    expect($sample->parameters)->toHaveCount(7)
        ->and($sample->parameters)->not->toContain('')
        ->and(TemplateVariable::ZoomUrl->isPrivate())->toBeTrue()
        ->and(TemplateVariable::JoiningNote->isPrivate())->toBeTrue()
        ->and(TemplateVariable::EventTitle->isPrivate())->toBeFalse()
        ->and(TemplateVariable::options())->toHaveCount(count(TemplateVariable::cases()));

    foreach (TemplateVariable::cases() as $variable) {
        expect($variable->sample())->not->toBe('')
            ->and($variable->getLabel())->not->toBe('');
    }
})->group('TG-APP-17');

test('şablon amaçları: Zoom bilgisi yalnızca bağlantı mesajında, iptal edilen etkinliğe yalnızca iptal bildirimi', function (): void {
    foreach (TemplateType::cases() as $type) {
        expect($type->getLabel())->not->toBe('')
            ->and($type->getDescription())->not->toBe('')
            ->and($type->suggestedVariables())->not->toBeEmpty()
            ->and($type->requiresJoinDetails())->toBe($type === TemplateType::ZoomLink)
            ->and($type->allowedForCancelledEvent())->toBe($type === TemplateType::Cancellation);
    }

    expect(TemplateType::options())->toHaveCount(5);
})->group('TG-APP-17');
