<?php

declare(strict_types=1);

use App\Filament\Resources\Sayings\Pages\ListSayings;
use App\Models\Saying;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\CommitsForFullText;
use Tests\Support\DailyWisdom\WisdomFactory;

uses(CommitsForFullText::class);

beforeEach(function (): void {
    // sayings, daily_wisdom_entries'in yabancı anahtarıyla başvurulan bir tablo: TRUNCATE edilemez, satırlar silinir.
    test()->commitForFullTextSearch();
    $this->beforeApplicationDestroyed(static fn () => DB::table('sayings')->delete());
});

test('söz araması (FULLTEXT) Türkçe büyük/küçük harf ve şapka farkını gözetmez; panel araması da aynı', function (): void {
    WisdomFactory::saying('İhlas yoksa irfân kapısı açılmaz.');
    WisdomFactory::saying('Özlem vuslatın anahtarıdır.');

    foreach (['irfan', 'İRFÂN', 'irfân', 'IHLAS'] as $query) {
        expect(Saying::query()->search($query)->pluck('text')->all())->toBe($query === 'IHLAS' ? [] : ['İhlas yoksa irfân kapısı açılmaz.']);
    }

    expect(Saying::query()->search('ihlâs kapı')->pluck('text')->all())->toBe(['İhlas yoksa irfân kapısı açılmaz.']);

    $user = User::factory()->editor()->create();

    try {
        $this->actingAs($user);

        Livewire::test(ListSayings::class)
            ->searchTable('İRFÂN')
            ->assertSee('İhlas yoksa irfân kapısı açılmaz.')
            ->assertDontSee('Özlem vuslatın anahtarıdır.');
    } finally {
        $user->delete();
    }
})->group('TG-DB-06', 'TG-APP-22');
