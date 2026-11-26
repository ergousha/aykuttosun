# Geçiş provası raporu (Paket E4)

**Tarih:** 26 Kasım 2026  
**Dal / commit:** `wave-e/e4-gecis-provasi` (`c132232bb31e61da92ce38a1371afb435c360092`; geri dönüş provası `HEAD~1` = `fc02b2123939841448f4e26f567b887c716b9455`)  
**Kapsam:** TG §11, TG-ENV-*, TG-CFG-*, TG-DB-11, TG-DB-12, [gecis.md](gecis.md) §1–§11 (Hostinger ve GitHub ayarlarına dokunmadan yerel yalıtılmış prova).

## 1. Prova ortamı

| Bileşen | Değer |
|---|---|
| Uygulama imajı | `aykuttosun-app:dev` (`PHP 8.5.13` + Apache, `zz-app.ini` salt okunur bağlı) |
| Geçici konteyner | `aykuttosun-e4-hostinger` (`--network aykuttosun`, `-p 8084:80`, `-w /srv/domain/public_html`) |
| Hostinger dizin düzeni | `/tmp/dalga-e-hostinger` → konteynerde `/srv/domain` (`.env` `chmod 600`, boş `app-data/`, `public_html/`) |
| Veritabanları | `prova_e4` (ana prova) ve `prova_e4_geri` (yedekten geri yükleme), `mariadb:11.8` (`aykuttosun-db-1`) |
| Apache kökü | `DocumentRoot /srv/domain/public_html`, `Options -Indexes +FollowSymLinks`, `AllowOverride All` |
| Üretim paketi | `bin/build-package /tmp/dalga-e-hostinger/public_html` (`140M`, `--no-dev`, Vite `public/build`, `RELEASE` = `c132232...`) |

## 2. PHP sınırları ve güvenlik denetimleri (TG §3.2, TG-ENV-07/08, TG-SEC-09)

- **PHP çalışma zamanı (`zz-app.ini`):**
  - `disable_functions`: `exec,shell_exec,system,passthru,proc_open,popen,symlink,link`
  - `memory_limit`: `256M`, `upload_max_filesize`: `64M`, `post_max_size`: `72M`
  - `allow_url_fopen`: `Off`, `display_errors`: `Off`, `expose_php`: `Off`, `date.timezone`: `UTC`
  - `www-data` kullanıcısının `/srv/domain/.env` okuma denetimi: `env_readable=yes`
- **Gizli yollar ve `.htaccess` (deploy öncesi ve sonrası HTTP 8084):**
  - `/.env`, `/vendor/autoload.php`, `/storage/logs/laravel.log`, `/bootstrap/cache/packages.php`, `/.git/HEAD`, `/.git/config`, `/composer.json`, `/composer.lock`, `/artisan`, `/RELEASE`, `/bootstrap/app.php`, `/config/app.php`, `/database/legacy/data.js` → tümü **403**
  - `/../.env`, `/../app-data/` (`curl --path-as-is`) → **400**
  - `/app-data` → **404** (`/app-data/` → `301` → `/app-data` → **404**)
  - `public/media/deneme.php` (hem `app:prepare-directories` öncesi `public/.htaccess` ile hem sonrası `public/media/.htaccess` ile) → **403** (betik çalıştırılmadı)
  - HTTP yanıt başlıkları: `Server: Apache` (`X-Powered-By` yok), `Content-Security-Policy` (nonce'lu), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Cross-Origin-Opener-Policy: same-origin`, `Permissions-Policy`.
- **HTTPS yönlendirmesi (`FORCE_HTTPS=true`):**
  - Geçici `FORCE_HTTPS=true` + `php artisan config:cache` sonrası:
    - `GET http://localhost:8084/health` → `301 Moved Permanently` (`Location: https://localhost:8084/health`)
    - `POST http://localhost:8084/health` → `308 Permanent Redirect` (`Location: https://localhost:8084/health`)
  - Ardından `FORCE_HTTPS=false` geri alındı.

## 3. İlk deploy ve kurulum adımları (`docs/gecis.md` §8)

1. **Deploy öncesi `/health`:** HTTP **503** (`{"status":"error","release":"c132232...","checks":{"database":"ok","migrations":"pending"}}` — ilk ön provada aynı şekilde doğrulandı).
2. **Tek cron (`php /srv/domain/public_html/artisan schedule:run`):**
   - `post-deploy` **39 sn** içinde tamamlandı: bakım modu (`errors::503`) → `app:prepare-directories` → `migrate --force` (43 migration) → `config:cache`, `route:cache`, `view:cache` → tam sayfa önbelleği sürüm artışı → bakım modu kapalı.
   - `whatsapp-scheduled-sends` (`16.76ms`), `queue-work` (`3sn`), `backup` (`23.94ms`, saat 03:00 dışı olduğu için atlandı) çalıştı.
   - `app-data/bootstrap-cache/` içinde `config.php`, `routes-v7.php`, `services.php` oluştu; `app-data/framework/views/` derlendi.
   - `app-data/app/private/deploy/release-state.json` → `"applied": "c132232bb31e61da92ce38a1371afb435c360092"`, `"failures": 0`.
3. **`GET http://localhost:8084/health`:** HTTP **200**, `{"status":"ok","release":"c132232bb31e61da92ce38a1371afb435c360092","checks":{"database":"ok","migrations":"ok"}}`.
4. **Üretim tohumu (`php /srv/domain/public_html/artisan db:seed --force`):**
   - `roles` = 2, `menus` = 4, `menu_items` = 31, `consent_texts` = 1, `pages` = 4 (`aydinlatma-metni` = `draft`; `aykut-tosun`, `iletisim`, `uygulama` = `published`).
   - Yerel geliştirme verileri kurulmadı: `users` = 0, `articles` = 0, `essays` = 0, `poems` = 0, `events` = 0, `message_templates` = 0.
5. **İlk yönetici (`php /srv/domain/public_html/artisan yonetici:olustur`):**
   - `--ad="Aykut Tosun" --eposta="yonetici@aykuttosun.org" --parola="***"` ile `users` satırı (`role_id = 2` [`admin`], `is_active = 1`, `email_verified_at` dolu) ve `audit_logs` (`action = create`, `auditable_type = App\Models\User`) oluştu; TOTP kurulum uyarısı yazdırıldı.

## 4. Veri aktarımı provası (`docs/gecis.md` §8a, TG-DB-12)

Dış ağa çıkılmadan (`wixstatic.com` / `tefekkurdenizi.com` indirilmeden), `App\Domain\Legacy\LegacyMediaCatalog` içindeki 11 uzak medya dosya adı için geçerli yerel sahte JPEG/PNG/PDF dosyaları üretilip `/srv/domain/app-data/app/private/aktarim/medya/` altına kondu:

- `portre.jpeg`, `eski-logo.png`, `risale-1-kapak.png` .. `risale-4-kapak.png`, `risale-1-pdf.pdf` .. `risale-4-pdf.pdf`, `makale-allahin-rahmetinden-umit-kesilir-mi-pdf.pdf`.

1. **İlk çalıştırma (`php /srv/domain/public_html/artisan aktar:hepsi --rapor=/srv/domain/app-data/aktarim-raporu.md`):** çıkış kodu **0**. 16 türün tamamı **TAMAM**, kaynak = hedef:
   - `medya`: 26 (11 uzak + 15 kurumsal logo), `ayar`: 3, `iletisim-kanali`: 10, `sayfa`: 3, `ayet`: 1, `hadis`: 1, `soz`: 55, `gunluk-takvim`: 1, `sohbet-serisi`: 4, `kulliyat-serisi`: 2, `eser`: 4, `makale`: 6, `deneme`: 10, `siir`: 12, `etkinlik`: 9, `vitrin`: 3.
2. **İkinci çalıştırma (`php /srv/domain/public_html/artisan aktar:hepsi`):** çıkış kodu **0**, 16 türün tamamında **Değişmeyen** = Kaynak (0 eklenen, 0 güncellenen, 0 atlanan) — tam idempotentlik.
3. **Eski adres denetimi (`php /srv/domain/public_html/artisan aktar:adresler`):** çıkış kodu **0**, **103 eski adresin hepsi TAMAM**.
4. **Sayfa duman denetimleri (HTTP 8084):** `/`, `/aykut-tosun`, `/kitaplar`, `/makale/allahin-rahmetinden-umit-kesilir-mi`, `/sozler`, `/iletisim`, `/sohbet/mesnevi` → tümü HTTP **200**.

## 5. Yedek ve geri yükleme provası (`docs/gecis.md` §11, TG-DB-11)

1. **`php /srv/domain/public_html/artisan yedek:al`:**
   - Çıktı: `/srv/domain/app-data/backups/aykuttosun-yedek-2026-11-26-132232.tar` (`4.7 MB`; `40 tablo`, `114 medya dosyası`).
   - `manifest.json` doğrulandı (`format = 1`, `release = c132232...`, `veritabani.sql.gz`).
2. **`php /srv/domain/public_html/artisan yedek:geri-yukle ... --veritabani=prova_e4_geri --medya=/srv/domain/app-data/geri-medya`:**
   - Çıkış kodu **0**: `438 SQL ifadesi`, `40 tablo / 625 satır`, `114 medya dosyası (4.3 MB)`, "Geri yükleme tamamlandı ve manifestle doğrulandı."
   - Satır sayıları doğrulandı: `media = 26`, `articles = 6`, `essays = 10`, `poems = 12`, `books = 4`, `sayings = 55`, `events = 9`, `users = 1`, `pages = 4`.
   - `public/media` içinde `114` medya dosyası + `1` `.htaccess` (`app:prepare-directories`) = `115` toplam dosya gözlendi; geri yüklenen medya sayısı `114` ile birebir eşleşti.
3. **`bin/yedek-dene` betiği:** geçici `geri_yukleme_denemesi` veritabanıyla çalıştırıldı, çıkış kodu **0** ("Geri yükleme denemesi başarılı (2026-11-26)").

## 6. Geri dönüş kuru koşumu (`docs/gecis.md` §10)

1. Önceki sürüm `HEAD~1` (`fc02b2123939841448f4e26f567b887c716b9455`) `bin/build-package` ile derlendi (`140M`).
2. `public_html/public/media/` (`114` dosya) korunarak `public_html` önceki sürümle değiştirildi.
3. `php /srv/domain/public_html/artisan schedule:run` çalıştırıldı:
   - `post-deploy` **3 sn** içinde tamamlandı; migration geri alınmadı (`migrations = 43`, `articles = 6` korundu).
   - `release-state.json` → `"applied": "fc02b2123939841448f4e26f567b887c716b9455"`.
   - `GET http://localhost:8084/health` → **200** (`"release":"fc02b2123939841448f4e26f567b887c716b9455"`).
   - `GET http://localhost:8084/` → **200**; `public/media` dosya sayısı `114` olarak korundu.

## 7. Bulunan boşluklar ve yapılan düzeltmeler

| Bulgu | Etki | Uygulanan çözüm |
|---|---|---|
| Üretim (`--no-dev`) paketinde `laravel/tinker` yok (`Command "tinker" is not defined`), Filament `make:filament-user` ise `role_id` ve `is_active` doldurmuyor | `docs/gecis.md` §8'de ilk yönetici oluşturma komutu eksikti | `app/Console/Commands/CreateAdminCommand.php` (`yonetici:olustur`) ve `tests/Feature/Access/CreateAdminCommandTest.php` eklendi; etkileşimli ve `--ad`/`--eposta`/`--parola` seçenekli, `Password::default()`, `Admin` rolü, `is_active = true`, denetim kaydı |
| K-B1-07 açık maddesi (yönetici TOTP kurulumu) | İlk girişte TOTP kurulum adımı geçiş listesinde yazılı değildi | `docs/gecis.md` §8 güncellendi (`Profil → Doğrulama uygulaması → Kur` + 8 kurtarma kodu) |
| `public/media/.htaccess` dosya sayımına giriyor | `find public_html/public/media -type f \| wc -l` çıktısı `115` verirken yedek manifesti `114` yazıyordu (yanlış alarm riski) | `docs/gecis.md` §1 ve §11'de `! -name .htaccess` filtresi ve `.htaccess` notu eklendi |
| Apache'nin `DocumentRoot` dışı dizinde `.htaccess` yok sayması | Yerel Hostinger düzeni provasında `/srv/domain/public_html` için `AllowOverride All` açıkça tanımlanmazsa Apache 403 dönüyor | Prova sanal konağında açıkça tanımlandı; canlı Hostinger'da zaten açık (`gecis.md` yapılandırması etkilenmedi) |
