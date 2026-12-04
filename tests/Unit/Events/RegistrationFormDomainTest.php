<?php

declare(strict_types=1);

use App\Domain\Events\EventMedium;
use App\Domain\Events\PhoneCountries;
use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationResult;
use App\Support\Events\ConsentNotice;
use App\Support\Events\RegistrationExport;
use App\Support\Events\TransferSummary;

/*
| Başvuru ve aktarım alanının saf parçaları (#65, TG-APP-15, TG-SEC-14).
*/

test('sonuç iletileri e-posta bilgilendirmesine göredir ve başarılı sonuçlar ayrılır', function (): void {
    expect(RegistrationResult::Received->title())->toBe('Başvurunuz alındı.')
        ->and(RegistrationResult::Received->message(EventMedium::Zoom))->toBe('Başvurunuz inceleniyor; onaylandığında katılım bilgilendirmesi e-posta ile tarafınıza iletilecektir.')
        ->and(RegistrationResult::Received->message(EventMedium::InPerson))->toBe('Başvurunuz inceleniyor; onaylandığında etkinlikle ilgili bilgilendirme e-posta ile tarafınıza iletilecektir.')
        ->and(RegistrationResult::Approved->title())->toContain('onaylandı')
        ->and(RegistrationResult::Approved->message(EventMedium::Zoom))->toContain('e-posta ile')
        ->and(RegistrationResult::Duplicate->message(EventMedium::Zoom))->toBe('Bu etkinlik için katılım talebiniz zaten alınmıştır.')
        ->and(RegistrationResult::Closed->message(EventMedium::Zoom))->toContain('başvurular şu an alınmıyor')
        ->and(RegistrationResult::Blocked->message(EventMedium::Zoom))->toContain('uygun değildir')
        ->and(array_map(static fn (RegistrationResult $result): bool => $result->isSuccessful(), RegistrationResult::cases()))
        ->toBe([true, true, false, false, false]);
})->group('TG-APP-15');

test('ülke kodu listesi: Türkiye başta, adlar Türkçe ve Türkçe sırada; seçilen ülkeye göre numara okunur', function (): void {
    $preferred = PhoneCountries::preferred();
    $others = PhoneCountries::others();

    expect(array_key_first($preferred))->toBe('TR')
        ->and($preferred['TR'])->toBe('Türkiye (+90)')
        ->and($preferred['DE'])->toBe('Almanya (+49)')
        ->and($others)->not->toHaveKey('TR')
        ->and(count($preferred) + count($others))->toBeGreaterThan(200)
        ->and(in_array('ABD Virjin Adaları (+1)', $others, true) || array_key_exists('VI', $others))->toBeTrue()
        ->and(PhoneCountries::isSupported('DE'))->toBeTrue()
        ->and(PhoneCountries::isSupported('XX'))->toBeFalse()
        ->and(PhoneCountries::isSupported(null))->toBeFalse()
        ->and(PhoneNumber::parseMobile('0151 23456789', 'DE')->e164())->toBe('+4915123456789')
        ->and(PhoneNumber::parseMobile('+90 555 000 00 01', 'DE')->e164())->toBe('+905550000001');

    $names = array_values($others);
    $sorted = $names;
    $collator = new Collator('tr_TR');
    usort($sorted, static fn (string $a, string $b): int => (int) $collator->compare($a, $b));

    expect($names)->toBe($sorted);
})->group('TG-APP-15');

test('onay kutusu metni kaçışlanır; "Aydınlatma Metni" bağlantı olur, yoksa sona eklenir', function (): void {
    $notice = new ConsentNotice('v1', 'Bilgilendirmeleri <b>kabul</b> ediyorum. Aydınlatma Metni’ni okudum.', '/sayfa/aydinlatma-metni');

    expect($notice->html())->toBe('Bilgilendirmeleri &lt;b&gt;kabul&lt;/b&gt; ediyorum. <a href="/sayfa/aydinlatma-metni" target="_blank" rel="noopener" data-test="aydinlatma-metni-baglantisi">Aydınlatma Metni</a>’ni okudum.')
        ->and(new ConsentNotice('v2', 'Kabul ediyorum.', '/sayfa/kvkk')->html())->toBe('Kabul ediyorum. (<a href="/sayfa/kvkk" target="_blank" rel="noopener" data-test="aydinlatma-metni-baglantisi">Aydınlatma Metni</a>)');
})->group('TG-SEC-14', 'TG-SEC-15');

test('CSV formül koruması ve aktarma özeti', function (): void {
    expect(RegistrationExport::escapeCsv('=1+1'))->toBe("'=1+1")
        ->and(RegistrationExport::escapeCsv('+90 555'))->toBe("'+90 555")
        ->and(RegistrationExport::escapeCsv('@SUM'))->toBe("'@SUM")
        ->and(RegistrationExport::escapeCsv('Ayşe'))->toBe('Ayşe')
        ->and(RegistrationExport::escapeCsv(''))->toBe('')
        ->and(RegistrationExport::escapeCsv(3))->toBe(3)
        ->and(new TransferSummary([1, 2, 3], 2, 1, 1, 1)->message())
        ->toBe('3 kişi aktarıldı · 2 kişi onaylandı · 1 kişi bu etkinliğe zaten başvurmuştu · 1 engelli veya pasif üye atlandı · 1 kayıt atlandı (anonimleştirilmiş, e-postasız veya aynı etkinlik).')
        ->and(new TransferSummary()->message())->toBe('0 kişi aktarıldı.');
})->group('TG-APP-16');
