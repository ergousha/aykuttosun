<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\ImportReport;
use App\Domain\Legacy\LegacyType;
use App\Domain\Legacy\TypeResult;

/**
 * Bir aktarım veya denetim çalıştırmasının ortak durumu: seçenekler, rapor ve aktarım kayıtları.
 */
final readonly class ImportContext
{
    public function __construct(
        public ImportOptions $options,
        public ImportReport $report,
        public ImportLedger $ledger,
    ) {}

    public function result(LegacyType $type): TypeResult
    {
        return $this->report->result($type);
    }
}
