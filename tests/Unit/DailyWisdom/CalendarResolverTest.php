<?php

declare(strict_types=1);

use App\Domain\DailyWisdom\CalendarResolver;
use App\Domain\DailyWisdom\DailySayingPicker;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\DailyWisdom\WisdomOrigin;
use App\Domain\DailyWisdom\WisdomSource;

/**
 * Bellek içi takvim: [tür => [gün => kimlik]], görünen kimlikler ve yayın sırası.
 */
function memorySource(array $calendar = [], array $visible = [], array $published = []): WisdomSource
{
    return new class($calendar, $visible, $published) implements WisdomSource
    {
        public function __construct(private array $calendar, private array $visible, private array $published) {}

        public function assigned(WisdomKind $kind, string $date): ?int
        {
            $id = $this->calendar[$kind->value][$date] ?? null;

            return $id !== null && in_array($id, $this->visible[$kind->value] ?? [], true) ? $id : null;
        }

        public function latestAssignedBefore(WisdomKind $kind, string $date): ?int
        {
            $days = $this->calendar[$kind->value] ?? [];
            krsort($days);

            foreach ($days as $day => $id) {
                if ($day < $date && in_array($id, $this->visible[$kind->value] ?? [], true)) {
                    return $id;
                }
            }

            return null;
        }

        public function latestPublished(WisdomKind $kind): ?int
        {
            return $this->published[$kind->value] ?? null;
        }

        public function pool(WisdomKind $kind): array
        {
            return $this->visible[$kind->value] ?? [];
        }
    };
}

test('takvim çözümleyici: o güne atanmış âyet, hadis ve söz gösterilir', function (): void {
    $resolver = new CalendarResolver(memorySource(
        ['ayet' => ['2026-11-24' => 3], 'hadis' => ['2026-11-24' => 8], 'soz' => ['2026-11-24' => 21]],
        ['ayet' => [3], 'hadis' => [8], 'soz' => [21, 22, 23]],
    ));

    $wisdom = $resolver->resolve('2026-11-24');

    expect($wisdom->date)->toBe('2026-11-24')
        ->and($wisdom->verse?->id)->toBe(3)->and($wisdom->verse?->origin)->toBe(WisdomOrigin::Assigned)
        ->and($wisdom->hadith?->id)->toBe(8)->and($wisdom->for(WisdomKind::Hadith)?->origin)->toBe(WisdomOrigin::Assigned)
        ->and($wisdom->for(WisdomKind::Saying)?->id)->toBe(21)->and($wisdom->saying?->origin)->toBe(WisdomOrigin::Assigned)
        ->and($wisdom->for(WisdomKind::Verse))->toBe($wisdom->verse);
})->group('TG-APP-06');

test('takvim çözümleyici: atama yoksa âyet/hadiste önceki en yakın atama, sözde havuz kullanılır', function (): void {
    $resolver = new CalendarResolver(memorySource(
        ['ayet' => ['2026-11-20' => 1, '2026-11-22' => 2, '2026-11-30' => 9], 'hadis' => ['2026-11-21' => 5]],
        ['ayet' => [1, 2, 9], 'hadis' => [5], 'soz' => [40, 41, 42]],
    ));

    $wisdom = $resolver->resolve('2026-11-24');

    expect($wisdom->verse?->id)->toBe(2)->and($wisdom->verse?->origin)->toBe(WisdomOrigin::Earlier)
        ->and($wisdom->hadith?->id)->toBe(5)->and($wisdom->hadith?->origin)->toBe(WisdomOrigin::Earlier)
        ->and($wisdom->saying?->origin)->toBe(WisdomOrigin::Pool)
        ->and($wisdom->saying?->id)->toBe(DailySayingPicker::pick('2026-11-24', [40, 41, 42]));
})->group('TG-APP-06');

test('takvim çözümleyici: görünmeyen (taslak, zamanlanmış, silinmiş) atama yok sayılır, son yayımlanana düşülür', function (): void {
    $resolver = new CalendarResolver(memorySource(
        ['ayet' => ['2026-11-24' => 6, '2026-11-01' => 7], 'soz' => ['2026-11-24' => 30]],
        ['ayet' => [11], 'hadis' => [], 'soz' => [31]],
        ['ayet' => 11],
    ));

    $wisdom = $resolver->resolve('2026-11-24');

    expect($wisdom->verse?->id)->toBe(11)->and($wisdom->verse?->origin)->toBe(WisdomOrigin::Latest)
        ->and($wisdom->hadith)->toBeNull()
        ->and($wisdom->saying?->id)->toBe(31)->and($wisdom->saying?->origin)->toBe(WisdomOrigin::Pool);
})->group('TG-APP-06');

test('takvim çözümleyici: hiç içerik yoksa her bölüm boştur', function (): void {
    $wisdom = new CalendarResolver(memorySource())->resolve('2026-11-24');

    expect($wisdom->verse)->toBeNull()->and($wisdom->hadith)->toBeNull()->and($wisdom->saying)->toBeNull();
})->group('TG-APP-06');

test('günlük hikmet türleri ve kaynak etiketleri', function (): void {
    expect(WisdomKind::Verse->contentType()->value)->toBe('ayet')
        ->and(WisdomKind::Hadith->contentType()->value)->toBe('hadis')
        ->and(WisdomKind::Saying->contentType()->value)->toBe('soz')
        ->and(array_map(fn (WisdomKind $kind): string => $kind->label(), WisdomKind::cases()))->toBe(['Günün Âyeti', 'Günün Hadîs-i Şerîfi', 'Günün Sözü'])
        ->and(array_map(fn (WisdomOrigin $origin): string => $origin->label(), WisdomOrigin::cases()))->toBe(['Takvimde atanmış', 'Önceki atama sürüyor', 'Son yayımlanan', 'Sözler havuzundan']);
});
