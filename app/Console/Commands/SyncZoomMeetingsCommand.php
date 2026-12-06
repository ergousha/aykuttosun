<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ZoomException;
use App\Support\Zoom\ZoomMeetingProvisioner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Yaklaşan gömülü Zoom toplantılarının ayarlarını (`join_before_host`, `waiting_room`, `mute_upon_entry`,
 * `allow_multiple_devices`) Zoom API üzerinde eşitler (#75).
 */
#[Signature('zoom:sync-meetings')]
#[Description('Yaklaşan gömülü Zoom toplantılarının ayarlarını Zoom API ile eşitler')]
final class SyncZoomMeetingsCommand extends Command
{
    public function handle(ZoomMeetingProvisioner $provisioner): int
    {
        try {
            $summary = $provisioner->syncUpcomingMeetings();
        } catch (ZoomException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $synced = $summary['synced'];
        $failed = $summary['failed'];

        if ($synced === 0 && $failed === 0) {
            $this->components->info('Eşitlenecek yaklaşan gömülü Zoom toplantısı bulunamadı.');

            return self::SUCCESS;
        }

        if ($failed > 0) {
            $this->components->warn("{$synced} toplantı eşitlendi, {$failed} toplantı eşitlenemedi.");

            return self::FAILURE;
        }

        $this->components->info("{$synced} yaklaşan Zoom toplantısı güncel ayarlarla eşitlendi.");

        return self::SUCCESS;
    }
}
