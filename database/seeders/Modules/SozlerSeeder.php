<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Media\MediaRole;
use App\Domain\Sayings\SimilarityThreshold;
use App\Domain\Settings\Settings;
use App\Models\DailyWisdomEntry;
use App\Models\Saying;
use App\Support\DailyWisdom\DailyWisdom;
use App\Support\DailyWisdom\LegacyWisdomImport;
use App\Support\DailyWisdom\WisdomCalendar;
use Database\Seeders\Support\FixtureMedia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sözler (C4): mükerrer söz eşiğinin varsayılanı (her ortamda, var olan değere dokunmaz) ve yalnızca yerel/test
 * ortamında eski sitenin 54 sözü + "günün sözü" (database/legacy/data.js, kayıpsız). Günün sözü bugünün takvim
 * satırına atanır (eski sitede ana sayfa onu gösteriyordu); ilk söze örnek ses dosyası bağlanır ("Sesli Dinle").
 * Tekrar çalıştırılabilir: söz tablosunda (çöp kutusu dahil) kayıt varsa sözlere ve takvime dokunmaz.
 */
class SozlerSeeder extends Seeder
{
    public function run(Settings $settings, LegacyWisdomImport $import, WisdomCalendar $calendar, DailyWisdom $wisdom): void
    {
        $settings->setDefault(SimilarityThreshold::KEY, SimilarityThreshold::DEFAULT);

        if (! app()->environment(['local', 'testing']) || Saying::query()->withTrashed()->exists()) {
            return;
        }

        $legacy = $import->read(database_path('legacy/data.js'));
        $sayings = $import->sayings($legacy['sozler'], Carbon::now()->subDays(30));

        if ($sayings !== [] && $sayings[0]->mediaIdsFor(MediaRole::Audio) === []) {
            $sayings[0]->syncMedia(MediaRole::Audio, FixtureMedia::audio(title: 'Söz: '.$sayings[0]->excerpt));
        }

        if ($legacy['gununSozu'] === null) {
            return;
        }

        $daily = $import->saying($legacy['gununSozu']);
        $today = $wisdom->today();
        $entry = DailyWisdomEntry::query()->whereDate('date', $today)->first();

        if ($entry?->saying_id === null) {
            $calendar->assign(WisdomKind::Saying, $daily->id, $today);
        }
    }
}
