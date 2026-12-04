<?php

declare(strict_types=1);

namespace Tests\Senaryo\Seeders;

use App\Domain\Members\RecoveryCodes;
use App\Domain\Members\Totp;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Models\Member;
use App\Models\Page;
use App\Support\Events\ConsentRecorder;
use Database\Seeders\Modules\EtkinlikSeeder as ModuleSeeder;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Support\Carbon;
use Tests\Senaryo\ScenarioSeeder;

/**
 * `uyelik` (tests/senaryolar/uyelik): site üyeliği ve panel kullanıcı/üye listesi senaryoları için tohum.
 * Parametreler:
 *   uye: { ad, eposta, parola, dogrulanmis (bool), mfa (bool) }
 *   admin: bool (true ise admin@ornek.test panel yöneticisi açılır)
 */
final class UyelikSeeder extends ScenarioSeeder
{
    public const string DEFAULT_PASSWORD = 'Senaryo-Uye-Parola-2026!';

    public function run(): void
    {
        app(SiteShellSeeder::class)->run(app(Settings::class));
        app(ModuleSeeder::class)->run(app(Settings::class), app(ConsentRecorder::class));
        Page::query()->where('slug', 'aydinlatma-metni')->update([
            'status' => ContentStatus::Published->value,
            'published_at' => Carbon::now()->subDay(),
        ]);

        if (($this->parameters['admin'] ?? false) === true) {
            new PanelUserSeeder()->withParameters(['email' => 'admin@ornek.test', 'role' => 'admin'])->run();
            $this->remember('admin_eposta', 'admin@ornek.test');
            $this->remember('admin_parola', PanelUserSeeder::PASSWORD);
        }

        $memberInput = $this->parameters['uye'] ?? null;

        if (is_array($memberInput)) {
            $password = is_string($memberInput['parola'] ?? null) ? $memberInput['parola'] : self::DEFAULT_PASSWORD;
            $verified = ($memberInput['dogrulanmis'] ?? true) === true;
            $mfa = ($memberInput['mfa'] ?? false) === true;
            $recoveryCodes = $mfa ? RecoveryCodes::generate() : null;

            $member = new Member([
                'full_name' => is_string($memberInput['ad'] ?? null) ? $memberInput['ad'] : 'Ayşe Yılmaz',
                'email' => is_string($memberInput['eposta'] ?? null) ? $memberInput['eposta'] : 'uye@ornek.test',
                'password' => $password,
                'city' => 'İstanbul',
                'is_active' => true,
            ]);
            $member->forceFill([
                'email_verified_at' => $verified ? Carbon::now()->subHour() : null,
                'mfa_secret' => $mfa ? Totp::generateSecret() : null,
                'mfa_recovery_codes' => $recoveryCodes,
                'mfa_confirmed_at' => $mfa ? Carbon::now()->subHour() : null,
            ]);
            $member->save();

            $this->remember('uye', [
                'id' => $member->id,
                'ad' => $member->full_name,
                'eposta' => $member->email,
                'parola' => $password,
                'kurtarma_kodu' => $recoveryCodes[0] ?? null,
            ]);
        }
    }
}
