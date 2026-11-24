<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BookSeries;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Külliyat serileri (Külliyat › Seriler): ContentPolicy kuralları (Editör + Admin; kalıcı silme yalnızca Admin).
 * Ek kural: eseri olan seri çöp kutusuna atılamaz, çöp kutusundakiler dahil eseri olan seri kalıcı silinemez. Seri
 * gizlenince eserleri de sitede görünmez olurdu; önce eserler başka seriye taşınmalı veya silinmelidir.
 */
final class BookSeriesPolicy extends ContentPolicy
{
    #[\Override]
    public function delete(User $user, Model $model): bool
    {
        return parent::delete($user, $model) && $model instanceof BookSeries && ! $model->hasActiveBooks();
    }

    #[\Override]
    public function forceDelete(User $user, Model $model): bool
    {
        return parent::forceDelete($user, $model) && $model instanceof BookSeries && ! $model->hasAnyBooks();
    }
}
