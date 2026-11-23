<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Models\Setting;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use JsonException;

/**
 * Önbellekli anahtar-değer ayarları (settings tablosu). Kullanım: settings('site.motto'),
 * settings()->bool('whatsapp.enabled'), settings()->set('whatsapp.token', $token, encrypted: true).
 *
 * - Değerler JSON olarak saklanır (dizgi, sayı, mantıksal, dizi).
 * - Hassas değerler (encrypted: true) uygulama anahtarıyla şifrelenir (TG-CFG-09); önbellekte de şifreli
 *   durur, yalnızca okunurken çözülür.
 * - Tüm ayarlar tek önbellek girdisindedir; Setting modeli kaydedilince/silinince önbellek temizlenir ve tam
 *   sayfa önbelleğinin sürümü artar.
 */
final class Settings
{
    public const string CACHE_KEY = 'settings:all';

    /** @var array<string, array{value: string|null, encrypted: bool}>|null */
    private ?array $rows = null;

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly Encrypter $encrypter,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $row = $this->rows()[$key] ?? null;

        if ($row === null || $row['value'] === null) {
            return $default;
        }

        return $this->decode($row['value'], $row['encrypted']) ?? $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->rows());
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        if (is_bool($value)) {
            return $value;
        }

        return is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : $default;
    }

    /**
     * @param  array<array-key, mixed>  $default
     * @return array<array-key, mixed>
     */
    public function array(string $key, array $default = []): array
    {
        $value = $this->get($key);

        return is_array($value) ? $value : $default;
    }

    /**
     * @param  bool|null  $encrypted  null: kayıt varsa mevcut şifreleme işaretini korur, yoksa şifresiz
     */
    public function set(string $key, mixed $value, ?bool $encrypted = null): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $encrypted ??= $setting->exists && $setting->is_encrypted;

        $json = $this->encodeJson($value);

        $setting->is_encrypted = $encrypted;
        $setting->value = $encrypted ? $this->encodeJson($this->encrypter->encryptString($json)) : $json;
        $setting->save();
    }

    /**
     * Anahtar veritabanında yoksa varsayılanı yazar (tohumlama); mevcut değere dokunmaz. Önbelleğe değil
     * tabloya bakar: veritabanı sıfırlandığında önbellekte kalmış eski değerler yanıltmasın.
     */
    public function setDefault(string $key, mixed $value, bool $encrypted = false): void
    {
        if (! Setting::query()->where('key', $key)->exists()) {
            $this->set($key, $value, $encrypted);
        }
    }

    public function forget(string $key): void
    {
        Setting::query()->where('key', $key)->first()?->delete();
    }

    /**
     * @return array<string, mixed> şifreli değerler çözülmüş hâliyle
     */
    public function all(): array
    {
        $values = [];

        foreach (array_keys($this->rows()) as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    public function flush(): void
    {
        $this->rows = null;
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{value: string|null, encrypted: bool}>
     */
    private function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        /** @var array<string, array{value: string|null, encrypted: bool}> $rows */
        $rows = $this->cache->rememberForever(self::CACHE_KEY, static function (): array {
            $rows = [];

            foreach (Setting::query()->orderBy('key')->get(['key', 'value', 'is_encrypted']) as $setting) {
                $rows[$setting->key] = ['value' => $setting->value, 'encrypted' => $setting->is_encrypted];
            }

            return $rows;
        });

        return $this->rows = $rows;
    }

    private function decode(string $raw, bool $encrypted): mixed
    {
        try {
            $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            if ($encrypted) {
                $value = is_string($value)
                    ? json_decode($this->encrypter->decryptString($value), true, 512, JSON_THROW_ON_ERROR)
                    : null;
            }
        } catch (JsonException|DecryptException) {
            // Bozuk veya başka anahtarla şifrelenmiş değer: varsayılan kullanılır.
            return null;
        }

        return $value;
    }

    private function encodeJson(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
