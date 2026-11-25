<?php

declare(strict_types=1);

namespace App\Support\Trash;

/**
 * Süresi dolan kayıtların kalıcı silinmesinin sonucu.
 */
final class TrashPurgeResult
{
    public int $deleted = 0;

    public int $skipped = 0;

    public bool $completed = true;

    /** @var array<string, int> tür anahtarı → silinen */
    public array $byType = [];

    public function summary(): string
    {
        return sprintf('%d kayıt kalıcı silindi, %d kayıt silinemedi%s.', $this->deleted, $this->skipped, $this->completed ? '' : ' (süre doldu, kalanı sonraki çalışmada)');
    }
}
