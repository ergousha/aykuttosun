<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * İlk veya yeni etkin Yönetici (admin) kullanıcısını oluşturur (TG-APP-01, TG-SEC-01).
 *
 * Üretim paketinde laravel/tinker yoktur; Filament'in make:filament-user komutu da role_id ve is_active
 * alanlarını doldurmaz. Bu komut parola politikasını (Password::default()), Admin rolünü ve denetim kaydını
 * (User modeli Auditable) tek adımda uygular (docs/gecis.md §8).
 */
#[Signature('yonetici:olustur
    {--ad= : Yöneticinin adı ve soyadı}
    {--eposta= : E-posta adresi}
    {--parola= : Parola (en az 12 karakter; verilmezse gizli sorulur)}')]
#[Description('Etkin Yönetici (admin) kullanıcısı oluşturur')]
final class CreateAdminCommand extends Command
{
    public function handle(): int
    {
        $role = Role::query()->named(RoleName::Admin)->first();

        if (! $role instanceof Role) {
            $this->components->error('Yönetici (admin) rolü bulunamadı; önce migration veya db:seed çalıştırın.');

            return self::FAILURE;
        }

        $name = $this->trimmedOption('ad') ?? trim((string) $this->ask('Ad Soyad'));
        $email = mb_strtolower($this->trimmedOption('eposta') ?? trim((string) $this->ask('E-posta')));
        $password = $this->rawOption('parola') ?? (string) $this->secret('Parola (en az 12 karakter)');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', Password::default()],
            ],
            [],
            [
                'name' => 'Ad Soyad',
                'email' => 'E-posta',
                'password' => 'Parola',
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        if (User::query()->where('email', $email)->exists()) {
            $this->components->error('Bu e-posta adresiyle kayıtlı bir kullanıcı zaten var.');

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role_id' => $role->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $user->save();

        $this->components->info(sprintf('Yönetici hesabı oluşturuldu: %s (%s).', $user->name, $user->email));
        $this->components->bulletList([
            'İlk girişten sonra Profil → Doğrulama uygulaması → Kur adımıyla TOTP iki adımlı doğrulamayı etkinleştirin (K-B1-07).',
            'Üretilen 8 kurtarma kodunu parola yöneticisinde saklayın.',
        ]);

        return self::SUCCESS;
    }

    private function trimmedOption(string $name): ?string
    {
        $value = $this->rawOption($name);

        return $value !== null ? trim($value) : null;
    }

    private function rawOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
