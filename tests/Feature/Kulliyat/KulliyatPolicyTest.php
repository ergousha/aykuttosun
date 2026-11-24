<?php

declare(strict_types=1);

use App\Models\Book;
use App\Models\BookSeries;
use App\Models\User;
use App\Policies\BookPolicy;
use App\Policies\BookSeriesPolicy;
use Illuminate\Support\Facades\Gate;
use Tests\Support\Kulliyat\KulliyatFixtures;

test('policy sınıfları modellere bağlıdır', function (): void {
    expect(Gate::getPolicyFor(Book::class))->toBeInstanceOf(BookPolicy::class)
        ->and(Gate::getPolicyFor(BookSeries::class))->toBeInstanceOf(BookSeriesPolicy::class);
})->group('TG-APP-01');

test('Editör ve Admin eser ve seri yönetir; kalıcı silme yalnızca Admin; pasif kullanıcı hiçbir şey yapamaz', function (): void {
    $editor = User::factory()->editor()->create();
    $admin = User::factory()->admin()->create();
    $inactive = User::factory()->editor()->create(['is_active' => false]);
    $book = KulliyatFixtures::book();
    $empty = KulliyatFixtures::series(['title' => 'Boş seri']);

    foreach (['viewAny', 'create', 'reorder', 'deleteAny', 'restoreAny'] as $ability) {
        expect($editor->can($ability, Book::class))->toBeTrue()
            ->and($admin->can($ability, BookSeries::class))->toBeTrue()
            ->and($inactive->can($ability, Book::class))->toBeFalse();
    }

    foreach (['view', 'update', 'delete', 'restore'] as $ability) {
        expect($editor->can($ability, $book))->toBeTrue()
            ->and($inactive->can($ability, $book))->toBeFalse();
    }

    expect($editor->can('forceDelete', $book))->toBeFalse()
        ->and($editor->can('forceDeleteAny', Book::class))->toBeFalse()
        ->and($admin->can('forceDelete', $book))->toBeTrue()
        ->and($admin->can('forceDeleteAny', BookSeries::class))->toBeTrue()
        // Eseri olan seri silinemez; boş seri Editör tarafından çöp kutusuna atılır, yalnızca Admin kalıcı siler.
        ->and($admin->can('delete', $book->series))->toBeFalse()
        ->and($admin->can('forceDelete', $book->series))->toBeFalse()
        ->and($editor->can('delete', $empty))->toBeTrue()
        ->and($editor->can('forceDelete', $empty))->toBeFalse()
        ->and($admin->can('forceDelete', $empty))->toBeTrue();
})->group('TG-APP-01');
