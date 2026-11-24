<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\DailyWisdom\WisdomDate;
use App\Domain\DailyWisdom\WisdomKind;
use App\Models\DailyWisdomEntry;
use App\Models\Hadith;
use App\Models\Verse;
use App\Support\DailyWisdom\DailyWisdom;
use App\Support\DailyWisdom\LegacyWisdomImport;
use App\Support\DailyWisdom\WisdomCalendar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Günlük hikmet (C1): eski sitenin günün âyeti ve hadisi (database/legacy/data.js) ile eski sitede yayımlanmış
 * önceki âyet ve hadisler; takvimde bugünden başlayan bir haftalık plan. Yalnızca yerel ve test ortamında
 * (üretimde veri aktarımı D4'tedir, K-A2-16). Tekrar çalıştırılabilir: âyet veya hadis tablosunda (çöp kutusu
 * dahil) kayıt varsa hiçbir şey yapmaz; böylece kopya oluşmaz ve editörün değiştirdiği kayıt geri gelmez.
 */
class GunlukHikmetSeeder extends Seeder
{
    /** Eski sitede (legacy dalı geçmişi) yayımlanmış âyetler: kaynak → meal. */
    public const array VERSES = [
        'Bakara Sûresi, 101' => 'Onlara, Allah katından ellerinde bulunan Kitab’ı (Tevrat’ı) doğrulayıcı bir peygamber gelince, kendilerine kitap verilenlerden bir kısmı, sanki bilmiyorlarmış gibi Allah’ın Kitab’ını (Tevrat’ı) arkalarına attılar.',
        'Bakara Suresi, 104' => 'Ey iman edenler! “Râ’inâ (bizi gözet)” demeyin, “unzurnâ (bize bak)” deyin ve dinleyin. Kâfirler için acıklı bir azap vardır.',
        'Bakara Suresi, 105' => 'Ne Kitab ehlinden inkâr edenler ve ne de Allah’a ortak koşanlar, Rabbinizden size bir iyilik gelmesini isterler. Oysa Allah, rahmetini dilediğine tahsis eder. Allah, büyük lütuf sahibidir.',
        'Bakara Suresi, 107' => 'Bilmez misin ki, göklerin ve yerin hükümranlığı Allah’ındır. Sizin için Allah’tan başka ne bir dost, ne de bir yardımcı vardır.',
        'Bakara Suresi, 111' => 'Bir de; “Yahudi ve Hıristiyanlardan başkası Cennet’e girmeyecek” dediler. Bu, onların kuruntuları! De ki: “Eğer doğru söyleyenler iseniz (iddianızı ispat edecek) delilinizi getirin.”',
        'Zümer Sûresi, 39/9' => 'De ki: “Hiç bilenlerle bilmeyenler bir olur mu?” Ancak akıl sahipleri öğüt alır.',
    ];

    /** Eski sitede yayımlanmış hadisler: [kaynak, giriş, metin]. */
    public const array HADITHS = [
        ['T2645 Tirmizî, İlim, 1', '', 'İbn Abbâs’ın naklettiğine göre, Resûlullah (sav) şöyle buyurmuştur: “Allah her kimin iyiliğini dilerse, onu dinde fakih kılar (dinin inceliklerini anlama konusunda ona'."\n".'kabiliyet verir).”'],
        ['D3664 Ebû Dâvûd, İlim, 12; HM8438 İbn Hanbel, II, 338', 'Ebû Hüreyre’den rivayet edildiğine göre, Resûlullah (sav) şöyle buyurmuştur:', '“Allah’ın rızası bir kimse kıyamet günü cennetin kokusunu (dahi)'."\n".'alamayacaktır.”'],
        ['M4487 Müslim, Akdiye, 15', '', 'Amr b. el-Âs, Allah Resûlü’nü (sav) şöyle derken işitmiştir: “Hâkim, hüküm verirken ictihad eder (gücü nispetinde çaba sarf eder) de sonunda isabetli karar verirse, iki sevap kazanır. Eğer ictihad eder de sonunda hata ederse, bir sevap kazanır.”'],
    ];

    public function run(LegacyWisdomImport $import, WisdomCalendar $calendar, DailyWisdom $wisdom): void
    {
        if (! app()->environment(['local', 'testing'])
            || Verse::query()->withTrashed()->exists()
            || Hadith::query()->withTrashed()->exists()) {
            return;
        }

        $legacy = $import->read(database_path('legacy/data.js'));
        $publishedAt = Carbon::now()->subDays(30);
        $verses = [];
        $hadiths = [];

        foreach (self::VERSES as $source => $text) {
            $verses[] = $import->verse(['kaynak' => $source, 'metin' => $text], $publishedAt)->id;
        }

        foreach (self::HADITHS as [$source, $intro, $text]) {
            $hadiths[] = $import->hadith(['kaynak' => $source, 'giris' => $intro, 'metin' => $text], $publishedAt)->id;
        }

        // Eski sitenin bugünkü âyeti ve hadisi en son yayımlanan olur (takvim boşsa da ana sayfada görünür).
        $todayVerse = $legacy['ayet'] === null ? null : $import->verse($legacy['ayet'])->id;
        $todayHadith = $legacy['hadis'] === null ? null : $import->hadith($legacy['hadis'])->id;

        if (DailyWisdomEntry::query()->exists()) {
            return;
        }

        $today = $wisdom->today();
        $calendar->plan(WisdomKind::Verse, array_values(array_filter([$todayVerse, ...array_reverse($verses)])), $today, 7);
        $calendar->plan(WisdomKind::Hadith, array_values(array_filter([$todayHadith, ...$hadiths])), $today, 7);

        // Takvim çözümleyicisinin "önceki atama sürer" kuralı: dünün kaydı da var.
        $calendar->assign(WisdomKind::Verse, $verses[0], WisdomDate::addDays($today, -1));
    }
}
