# Güvenlik İncelemesi (Paket E2)

Bu belge, Aykut Tosun dijital külliyat ve sohbet portalının **Dalga E – Paket E2** kapsamında yürütülen güvenlik incelemesini (`docs/gereksinimler/teknik-gereksinimler.md` §7 `TG-SEC-01..18` ve OWASP ASVS L2 yaklaşımı) belgelemektedir.

- **Tarih:** 26 Kasım 2026
- **İnceleme Dalı / Çalışma Ağacı:** `wave-e/e2-guvenlik` (`/Users/eakin/Projects/ergousha/aykuttosun-wt/aykuttosun-e2`)
- **İzole Üretim Ortamı:** `aykuttosun-e2-prod` konteyneri (`aykuttosun-app:dev`, `APP_ENV=production`, `APP_DEBUG=false`, `http://localhost:8082` / `http://aykuttosun-e2-prod`, veritabanı `dev_e2`)

---

## 1. Kapsam ve Metodoloji

### 1.1 Kapsam
- **Uygulama katmanı:** Laravel 12 / Filament 5 paneli (`app/Filament/**`, `app/Policies/**`), kamusal site ve önizleme denetleyicileri (`app/Http/Controllers/**`), ara yazılımlar (`app/Http/Middleware/**`), güvenlik/doğrulama destek sınıfları (`app/Providers/SecurityServiceProvider.php`, `app/Support/**`, `app/Domain/**`).
- **Altyapı ve yapılandırma:** `docker/Dockerfile`, `docker/php/app.ini`, `docker/apache/app.conf`, `.htaccess`, `public/.htaccess`, `resources/stubs/media.htaccess`, `docker-compose.yml`, `.github/workflows/deploy.yml`.
- **Bağımlılıklar ve depo geçmişi:** `composer.lock`, `package-lock.json`, Git geçmişi.

### 1.2 Metodoloji
1. **Statik analiz ve sır taraması:** `bin/sast semgrep` (özel güvenlik kuralları), `bin/sast psalm` (taint analizi), `bin/sast trivy` (yapılandırma/Dockerfile), `make audit` (`composer audit` + `npm audit --audit-level=high`), `make secrets` (`gitleaks`).
2. **İzole üretim benzeri konteyner ve DAST:** `bin/npm run build` sonrası `APP_ENV=production`, `APP_DEBUG=false` ile çalışan `aykuttosun-e2-prod` üzerinde OWASP ZAP baseline taraması (`zap-baseline.py`) ve headless Google Chrome ile `tests/Browser/csp-probe.mjs` / doğrulama betikleri.
3. **Saldırgan bakış açılı el ile doğrulama ve otomatik regresyon:** Her `TG-SEC-*`, `TG-APP-*`, `TG-ENV-*` ve `TG-CFG-*` gereksinimi için `curl`/PHP/Chrome yoklamaları ve Pest güvenlik paketleri.

---

## 2. OWASP ASVS L2 Uyum Özeti

| ASVS Bölümü | İlgili TG Maddeleri | Durum | Özet Kanıt / Not |
| --- | --- | --- | --- |
| **V2 Kimlik Doğrulama** | `TG-SEC-01`, `02`, `03`, `06` | Uygun | Argon2id (`config/hashing.php`), min. 12 karakter + `NotPwnedVerifier` (`SecurityServiceProvider`), kademeli hesap+IP kilitleme (`LoginThrottle`: 5 denemede 1/5/15/60 dk; aksanlı e-posta normalleştirme), zorunlu TOTP 2FA (`TwoFactorTest`), "Beni Hatırla" kapalı. |
| **V3 Oturum Yönetimi** | `TG-SEC-04` | Uygun | Veritabanı oturumu, girişte oturum yenileme, 12 saat (720 dk) boşta kalma süresi, üretimde `HttpOnly`/`Secure`/`SameSite=Lax`, parola değişikliği ve hesap pasifleştirmede tüm oturumların sonlandırılması (`SessionTerminator`, `SessionTest`). |
| **V4 Erişim Denetimi** | `TG-APP-01`, `TG-DB-10`, `TG-SEC-14`, `15` | Düzeltildi ve Uygun | Policy'ler (`AdminOnlyPolicy`, `ContentPolicy`, `ConsentTextPolicy`, `MessageTemplatePolicy`, `ParticipantPolicy`, `EventRegistrationPolicy`) + Livewire eylemlerinde açık `->authorize(...)` ve sunucu doğrulaması; `AdminAuthorizationTest` ile URL + Livewire doğrulandı. |
| **V5 Doğrulama, Temizleme ve Dosya Yükleme** | `TG-SEC-08`, `11`, `12` | Uygun | HTML temizleme (`HtmlSanitizer` / `symfony/html-sanitizer`), çok katmanlı medya denetimi (`FileInspector` MIME+büyülü bayt+boyut, `PolyglotScanner`, yeniden işleme, `media.htaccess` ile PHP çalıştırma engeli), dosya yolu sızdırmazlığı (`MediaUploadTest`). |
| **V6 Kriptografi ve Parola Sıfırlama** | `TG-SEC-01`, `03` | Uygun | Argon2id (`memory=65536`, `time=4`, `threads=1`), tek kullanımlık 60 dk sıfırlama belirteci (`PasswordResetTest`), `TrustHosts` ile `Host: evil.test` -> `400`. |
| **V7 Hata Yönetimi ve Günlükleme** | `TG-SEC-13`, `18`, `TG-APP-15` | Uygun | Üretimde `APP_DEBUG=false`, sade hata sayfaları (`resources/views/errors/minimal.blade.php`), `X-Powered-By` kapalı (`app.ini`), denetim günlüğü (`AuditTrailTest`), günlüklerde telefon maskelemesi (`MaskPhoneNumbers`, `PhoneLoggingTest`). |
| **V8 Kişisel Veri Koruma (KVKK)** | `TG-SEC-13`, `14`, `15`, `TG-APP-14` | Uygun | Katılımcı/başvuru verisi yalnızca panelde; anonimleştirme (`ParticipantAnonymizer`), JSON dışa aktarma (`ParticipantDataExport`), onay sürümü + zaman damgası (`ConsentText`), Zoom alanları yalnızca e-posta/WhatsApp mesajında (`WhatsApp/PrivacyTest`, site/arama/sitemap/RSS dışı). |
| **V9 İletişim ve Çıkış Denetimi** | `TG-SEC-07`, `16` | Uygun | `FORCE_HTTPS=true` ile 301 yönlendirme ve 1 yıllık HSTS (`includeSubDomains`); `OutboundAllowlist` global HTTP middleware'i ile izin verilen alan adları ve `localhost`/özel IP engeli; `allow_url_fopen=Off` (`app.ini`). |
| **V13 API, Webhook ve Bot Koruması** | `TG-SEC-05`, `10`, `TG-CFG-09` | Uygun | CSRF koruması (`CsrfTest`), named rate limit'ler (`StrictThrottle`: `login=10`, `password-reset=5`, `katilim=5`, `arama=30`, `dinle=60`, `whatsapp-webhook=600`), Turnstile üretimde `fake` yok sayılır ve anahtarsız kapalı başarısız olur, WhatsApp webhook'ta `X-Hub-Signature-256` (`VerifyWhatsAppSignature`). |
| **V14 Güvenli Yapılandırma ve Başlıklar** | `TG-SEC-09`, `TG-ENV-06..08`, `TG-CFG-05`, `TG-TST-05` | Düzeltildi ve Uygun | Katı nonce tabanlı CSP (`ContentSecurityPolicy`), `SecurityHeaders` (404/500/503 ve PageCache HIT dahil her istekte taze nonce), Apache statik varlıkları için `nosniff` eklendi, `/health` `APP_DEBUG=true` iken 500 döner, `/_test/*` üretimde 404, gizli dosyalar 403. |

---

## 3. Otomatik Tarama Sonuçları

| Araç | Komut / Kapsam | Sonuç | Değerlendirme |
| --- | --- | --- | --- |
| **Semgrep** | `bin/sast semgrep` (91 kural, 818 dosya) | `0 bulgu` (çıkış 0) | Temiz. |
| **Psalm Taint** | `bin/sast psalm` (statik leke analizi) | `0 bulgu` (`Psalm taint analizi: bulgu yok.`) | Temiz. |
| **Trivy** | `bin/sast trivy` (`HIGH,CRITICAL` yapılandırma) | `0 bulgu` (çıkış 0) | `.trivyignore.yaml` içinde yerel/araç Dockerfile'ları için 2 belgelenmiş `DS-0002` muafiyeti var; üretim imajı (`docker/Dockerfile`) temiz. |
| **Gitleaks** | `make secrets` (213 commit, ~13,97 MB) | `0 sızıntı` (`no leaks found`) | Temiz; `.gitleaks.toml` içinde yalnızca yerel sahte geliştirici bilgileri hariç tutulmuş. |
| **Composer Audit** | `make audit` | İlk çalıştırmada **6 CVE** (`EXIT 2`) → güncelleme sonrası **`0 zafiyet`** | Bulgu #1 kapsamında `symfony/*` paketleri `v8.1.12`'ye yükseltildi. Yalnızca dev bağımlılığı `symplify/rule-doc-generator-contracts` terk edilmiş (abandoned) uyarısı kaldı (üretim `--no-dev` kurulumuna girmez). |
| **npm Audit** | `make audit` (`--audit-level=high`) | **`0 high/critical`** (çıkış 0); `8 moderate` | Tüm `moderate` uyarılar geliştirme bağımlılıklarında (`glob`/`minimatch` üzerinden Prettier, Mocha, EditorConfig, Cypress); üretim imajına yalnızca derlenmiş `public/build` varlıkları alınır. |
| **OWASP ZAP Baseline** | `zap-baseline.py -t http://aykuttosun-e2-prod -I -j` (100 URL, 79 uç) | `PASS: 64`, **`WARN: 4`**, `FAIL: 0` | `[10021]` statik dosyalarda eksik `nosniff` düzeltildi (Bulgu #4); diğer 3 uyarı Bölüm 6'da kabul edildi. |
| **Chrome CSP / D2 Taraması** | `tests/Browser/csp-probe.mjs` + hedefli Chrome oturum doğrulaması (`http://localhost:8082`) | **0 CSP ihlali, 0 JS hatası** | `csp-probe.mjs` listesine Dalga D2 WhatsApp sayfaları/modalları eklendi. İlk çalıştırmada container tmpfs `storage/backups` `root` sahipliği nedeniyle 2 sayfada (`chown` sonrası giderildi) `500` görüldü; ardından izole Admin & Editör tarayıcı bağlamlarında 7 Admin/D2 sayfası `200`, 3 yalnızca-Admin sayfası Editör için `403`, `0` CSP/JS hatası doğrulandı. |

---

## 4. El İle Saldırgan Doğrulaması ve `TG-SEC-*` Kanıtları

İzole `aykuttosun-e2-prod` (`APP_ENV=production`, `APP_DEBUG=false`, `CACHE_STORE=database`, `PAGE_CACHE_STORE=database`, `SESSION_DRIVER=database`) ve Pest güvenlik paketi üzerinde doğrulanan başlıca kontroller:

- **Gizli Yollar ve Üretim Sınırları (`TG-ENV-08`, `TG-TST-05`):**
  - `/.env`, `/vendor/autoload.php`, `/storage/logs/laravel.log`, `/bootstrap/cache/packages.php`, `/.git/HEAD`, `/composer.json`, `/composer.lock`, `/artisan`, `/phpunit.xml` isteklerinin tümü `403` döndü.
  - `/_test/seed/foo` ve `/_test/saat` üretim ortamında `404` döndü.
- **Host Header Spoofing & Parola Sıfırlama (`TG-SEC-03`):**
  - `Host: evil.test` başlığıyla `/` ve `/panel/password-reset/request` istekleri `TrustHosts` tarafından `400 Bad Request` ile reddedildi (`PasswordResetTest` tek kullanımlık / 60 dk belirteç ve aktif oturum iptalini doğrular).
- **Güvenlik Başlıkları, CSP Nonce ve HSTS (`TG-SEC-07`, `TG-SEC-09`, `TG-ENV-07`):**
  - `/` MISS ve `X-Page-Cache: HIT` yanıtlarında farklı nonce (`strict-dynamic`, `object-src 'none'`, `frame-ancestors 'none'`) ve `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin` başlıkları doğrulandı.
  - `FORCE_HTTPS=true` ve `SESSION_SECURE_COOKIE=true` ile HTTP `/` -> `301 https://localhost:8082/`, HTTPS `/panel/login` yanıtında `Strict-Transport-Security: max-age=31536000; includeSubDomains` ve `aykut-tosun-session` çerezinde `secure; httponly; samesite=lax` bayrakları doğrulandı.
  - `/olmayan-sayfa-xyz` (404), bakım sayfası (`503`), `/panel/login` ve `/etkinlik/.../katilim` (`Cache-Control: no-store, private` ve `challenges.cloudflare.com` izinli CSP) doğrulandı.
- **Dosya Yükleme ve Apache PHP Çalıştırmama (`TG-SEC-11`, `TG-SEC-12`):**
  - `aykuttosun-e2-prod` içinde `public/media/probe.php` ve `/media/ab/cd/probe.php.jpg` istekleri Apache tarafından `403 Forbidden` ile engellendi (`MediaUploadTest` polyglot, SVG->PNG, HTML->PDF ve çift uzantı saldırılarını sınar).
- **Turnstile ve WhatsApp Webhook (`TG-SEC-05`, `TG-CFG-09`):**
  - Üretimde `TURNSTILE_DRIVER=fake` yapılandırması yok sayılır (`usesFake=false`) ve anahtarsız doğrulamada fail-closed (`false`) döner.
  - `/whatsapp/webhook` üzerinde belirteçsiz `GET` `403`, imzasız veya geçersiz `X-Hub-Signature-256` ile `POST` `403` döner (`WebhookEndpointTest`).
- **Zoom Gizliliği (`TG-APP-14`):**
  - `/etkinlikler`, `/sitemap.xml`, `/arama?q=zoom` ve `/arama?q=kelam` yanıtlarında `zoom` / `zoom_url` / `zoom_passcode` ifadesi `0` eşleşme verdi (`WhatsApp/PrivacyTest`).
- **Yetkilendirme, Hız Sınırlama, 2FA, Çıkış İzin Listesi, Hata İfşası (`TG-APP-01`, `TG-SEC-01..18`):**
  - `AdminAuthorizationTest`, `UserManagementTest`, `LoginThrottleTest`, `RateLimitTest`, `TwoFactorTest`, `CsrfTest`, `SessionTest`, `ErrorDisclosureTest`, `PasswordPolicyTest`, `AuditTrailTest`, `PhoneLoggingTest`, `ParticipantAnonymizerTest`, `EventPoliciesTest`, `RouteGroupsTest`, `TestingEndpointsTest`, `HealthTest` ve `SecurityHeadersTest` ile kapsanmıştır.

---

## 5. Tespit Edilen Bulgular ve Düzeltmeler

| # | Önem | TG / ASVS | Bulgu ve Kanıt | Düzeltme ve Regresyon Doğrulaması |
| --- | --- | --- | --- | --- |
| **1** | **Yüksek** | `TG-SEC-17` / V14 | `make audit` taramasında 25 Kasım 2026 tarihli **6 CVE** tespit edildi: `symfony/html-sanitizer` (CVE-2026-133756), `symfony/http-kernel` (CVE-2026-133743), `symfony/mailer` (CVE-2026-133751, CVE-2026-133755), `symfony/routing` (CVE-2026-133746, CVE-2026-133754) — tümü `< 8.1.12`. | `composer update symfony/html-sanitizer symfony/http-kernel symfony/mailer symfony/routing -W` ile paketler `v8.1.12`'ye güncellendi. Güncelleme sonrası `make audit` 0 güvenlik uyarısı döndürdü. |
| **2** | **Orta** | `TG-CFG-05`, `TG-ENV-06` / V14 | `aykuttosun-e2-prod` ortamında `APP_ENV=production` ve `APP_DEBUG=true` ile `/health` çağrıldığında `200 OK` döndü. Neden: `SecurityServiceProvider::boot()` üretimde `app.debug`'ı `false` yaptıktan sonra `HealthController` başlangıçta `APP_DEBUG=true` olduğunu göremiyordu. | `SecurityServiceProvider::boot()` açılış değerini `security.debug_enabled` olarak kaydeder; `HealthController` `production`/`staging` ortamlarında `app.debug` veya `security.debug_enabled` `true` ise bilgi sızdırmadan (`{"status":"error"}`, `no-store`, `noindex`) `500` döner. `aykuttosun-e2-prod` üzerinde ve `tests/Feature/Security/HealthTest.php` (`TG-TST-10`, `TG-CFG-05`) ile doğrulandı. |
| **3** | **Orta** | `TG-APP-01`, `TG-DB-10`, `TG-SEC-14`, `TG-SEC-15` / V4 | `Trash` (`retention`, `forceDelete`, `forceDeleteSelected`) ve `ParticipantActions` (`export`, `erase`) aksiyonlarında `->visible(...)` yanında açık Filament `->authorize(...)` tanımları eksikti ve tüm yalnızca-Admin uçların Livewire bileşen/aksiyon çağrılarını tek yerde sınayan bir regresyon paketi yoktu. | `Trash.php` ve `ParticipantActions.php` eylemlerine açık `->authorize(...)` ve sunucu tarafı `abort_unless(..., 403)` eklendi; `tests/Feature/Security/AdminAuthorizationTest.php` (`TG-TST-10`, `TG-APP-01`) yazıldı ve tüm URL + Livewire + Apache Chrome testleriyle doğrulandı. |
| **4** | **Düşük** | `TG-SEC-09` / V14 | OWASP ZAP `[10021]` uyarısı Apache tarafından doğrudan sunulan statik varlıklarda (`/build/assets/*.woff2`, `/icons/*.png`) `X-Content-Type-Options: nosniff` başlığının eksik olduğunu gösterdi. | `public/.htaccess` içine `Header setifempty X-Content-Type-Options "nosniff"` eklendi (bkz. `K-ED-01`: `always` yerine `onsuccess` tablosuyla `public/media/.htaccess`'teki başlığın çiftlenmesini önler); `/build/assets/site-*.js`, `/icons/icon-192.png` ve `/media/*` üzerinde tek `nosniff` doğrulandı (`MediaApacheTest`). |

---

## 6. Kabul Edilen Riskler ve Tasarımsal İstisnalar

1. **ZAP `[10063]` (`Permissions-Policy` yalnızca statik JS varlığında yok):** Uygulamanın sunduğu tüm HTML sayfaları `Permissions-Policy` başlığını taşır; tekil statik `.js` dosyalarında bu başlığın bulunmaması düşük risk olarak kabul edildi (`K-E2-04`).
2. **ZAP `[90004]` (`Cross-Origin-Embedder-Policy` / `Cross-Origin-Resource-Policy` yok):** `Cross-Origin-Opener-Policy: same-origin` etkindir. `COEP: require-corp` başlığı `youtube-nocookie.com` video gömülerini ve Cloudflare Turnstile widget'ını bozabileceği için uygulanmamıştır (`K-E2-04`).
3. **ZAP `[10049]`, `[10049-3]` ve `[120000]` (önbelleklenebilir kamusal içerik ve `localStorage` `td-theme`, `td-rs`):** Kamusal sayfaların veritabanı `PageCache` ile sunulması (`K-A2-11`), istek başına taze CSP nonce üretimi (`K-B1-08`) ve istemcinin yalnızca tema/okuma konumunu `localStorage`'da tutması tasarımsaldır ve hassas veri içermez.
4. **Geliştirme bağımlılıkları (`npm audit` 8 `moderate` uyarı ve terk edilmiş `symplify/rule-doc-generator-contracts`):** Tümü yalnızca geliştirme/biçimlendirme/test araçlarıdır; üretim Docker imajında (`--no-dev`, yalnızca `public/build`) yer almazlar.
5. **Parola sızıntı servisi zaman aşımı (`K-B1-02`):** `NotPwnedVerifier` 5 sn içinde `api.pwnedpasswords.com` yanıt vermezse yönetici panelinin kilitlenmemesi için hata günlüğe yazılarak parola kabul edilir.
6. **Yerel/araç Dockerfile'larında `DS-0002` (`.trivyignore.yaml`):** `docker/Dockerfile.local` ve `docker/araclar/Dockerfile` yalnızca yerel geliştirme içindir; üretim imajı `docker/Dockerfile` muafiyet içermez.
