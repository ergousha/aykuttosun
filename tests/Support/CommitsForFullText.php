<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * InnoDB FULLTEXT indeksi yalnızca COMMIT edilmiş satırları görür; RefreshDatabase ise her testi bir
 * işlem (transaction) içinde koşar. Arama (MATCH … AGAINST) deneyen testler setUp'ta
 * commitForFullTextSearch() çağırır: açık işlem kapatılır ve test sonunda verilen tablolar boşaltılır.
 *
 * Kullanım (Pest): uses(CommitsForFullText::class); beforeEach(fn () => $this->commitForFullTextSearch('articles'));
 */
trait CommitsForFullText
{
    /** @var list<string> Çekirdek trait'lerin her kayıtta yazdığı tablolar */
    private array $fullTextSideTables = ['revisions', 'audit_logs'];

    protected function commitForFullTextSearch(string ...$tables): void
    {
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        $this->beforeApplicationDestroyed(function () use ($tables): void {
            foreach ([...$tables, ...$this->fullTextSideTables] as $table) {
                DB::table($table)->truncate();
            }
        });
    }
}
