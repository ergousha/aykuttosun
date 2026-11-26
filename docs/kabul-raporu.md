# Dalga E – Kabul Kriterleri Raporu ve Sahibine Kalanlar

Bu belge, `aykuttosun.org` Laravel 13 + Filament 5 projesinin [Teknik Gereksinimler §12](gereksinimler/teknik-gereksinimler.md#12-kabul-kriterleri-ve-a%C3%A7%C4%B1k-konular) kabul kriterlerine göre canlıya hazırlık durumunu, yalnızca depo sahibinin uygulayabileceği adımları ve açık teknik konuların özetini sunar.

## 1. TG §12 Kabul Kriterleri Tablosu

| # | Kabul Kriteri (TG §12) | Durum | Kanıt |
|---|---|---|---|
| 1 | Bölüm 9.3'teki kataloğun tamamı otomatik testle karşılanmıştır ve `main`'de tüm zorunlu kontroller yeşildir | Yerelde doğrulandı (`main` PR/merge sahibinde) | [gereksinim-matrisi.md](gereksinim-matrisi.md) (§9.3: 16/16 modül eşlendi, `TG-APP-01..25` ve `TG-SEC-01..18` 43/43 testli, `RequirementTraceabilityTest` kalıcı kapısı); `feat/yeni-yapi` üzerinde `make lint`, `make test`, `make senaryo` yeşil. `main`'e PR açılıp zorunlu CI kapılarının geçilmesi sahibinin onayındadır. |
| 2 | `main` ve `production` koruma kuralları etkindir; doğrudan push denemesi reddedilmektedir | Sahibinin elle yapması gerekiyor | Ruleset JSON dosyaları `.github/rulesets/*.json` altında ve kurulum komutları [github-kurulum.md](github-kurulum.md) belgesinde hazırdır. Depo yöneticisi yetkisiyle GitHub API üzerinden uygulanmalıdır. |
| 3 | Depo geçmişinde gizli bilgi yoktur; üretim `.env` dosyası `public_html` dışındadır ve `TG-ENV-07` duman testi geçmektedir | Otomatik doğrulandı + yerelde provası yapıldı | `make secrets` (`gitleaks`: 0 sızıntı); Hostinger dizin düzeni (`public_html` dışında `.env` chmod 600 ve `app-data/`) [gecis-provasi.md](gecis-provasi.md) provasında doğrulandı; `/.env`, `/.git`, `/vendor`, `/storage`, `/bootstrap/cache`, `/composer.*` HTTP 403/404, `public/media/*.php` 403, `tests/senaryolar/guvenlik/gizli-yollar.feature` (`@duman`) geçmektedir. |
| 4 | Bölüm 3.2'deki PHP ayarları hPanel'de uygulanmıştır | Sahibinin elle yapması gerekiyor (yerel eşleniği doğrulandı) | `docker/php/app.ini` üretimdeki hedefleri (`memory_limit=256M`, `max_execution_time=60`, `allow_url_fopen=Off`, `disable_functions`, `upload_max_filesize=64M`, `post_max_size=72M`) yansıtır ve yerel/prova konteynerinde doğrulanmıştır. Hostinger hPanel → PHP Yapılandırması üzerinde elle uygulanması ve gerçek `disable_functions` listesinin `phpinfo()`'dan teyidi gerekir ([gecis.md](gecis.md) §0, §5). |
| 5 | Veri aktarım raporunda kaynak ve hedef kayıt sayıları tür bazında eşittir (`TG-DB-12`) | Yerelde provası yapıldı | [gecis-provasi.md](gecis-provasi.md) içinde `aktar:hepsi` komutu 16 türün tamamında `TAMAM` (kaynak = hedef, çıkış kodu 0) ve ikinci çalıştırmada %100 `Değişmeyen` (idempotent) olarak doğrulandı; `aktar:adresler` 103/103 eski adresi geçirdi. Geçişte canlı/hazırlık veritabanlarında tekrarlanacaktır ([gecis.md](gecis.md) §8a, §9). |
| 6 | Bir yedekten yerel ortama geri yükleme başarıyla denenmiştir | Yerelde provası yapıldı | [gecis-provasi.md](gecis-provasi.md) içinde `yedek:al` ile üretilen `.tar` arşivi hem `yedek:geri-yukle` (geçici `prova_e4_geri` DB) hem `bin/yedek-dene` ile geri yüklenerek tablo/satır ve medya dosya sayılarının `manifest.json` ile birebir eşleştiği doğrulandı. |
| 7 | Performans bütçesi (bölüm 6) canlı sitede karşılanmaktadır | Yerelde provası yapıldı (canlıda sahibinin doğrulaması gerekir) | Üretim-benzeri konteynerde 24 URL'nin tamamı `.lighthouserc.json` eşiklerini geçti (`performance = 0,95–1,00`, `accessibility = 1,00`, `LCP = 642–2195 ms`, önbellekli `TTFB < 300 ms`); 1x→10x sorgu bütçesi sabitlendi (`QueryBudgetTest`). Canlı yayın sonrası `PRODUCTION_URL` tanımlanarak `nightly.yml` Lighthouse işi çalıştırılmalıdır. |
| 8 | iPhone Safari ve Android Chrome'da uygulama kurulumu ve çevrimdışı okuma elle doğrulanmıştır | Sahibinin elle yapması gerekiyor | PWA manifest (`/manifest.webmanifest`), Service Worker (`/sw.js`) ve ziyaret edilen sayfa/sözlerin çevrimdışı önbellekten okunması gerçek Chrome'da doğrulandı (`PwaTest` + E3 Chrome denemesi). Gerçek iOS Safari ve Android Chrome cihazlarında kurulum ve çevrimdışı okuma hazırlık/canlı ortamında elle denenmelidir. |

Ek güvenlik ve operasyon kontrolleri:
- **Güvenlik incelemesi (OWASP ASVS L2):** [guvenlik-incelemesi.md](guvenlik-incelemesi.md) — `Semgrep`, `Psalm taint`, `Trivy`, `composer/npm audit`, `gitleaks` ve `OWASP ZAP` taramaları tamamlandı; 6 Symfony CVE'si güncellendi, üretimde `APP_DEBUG=true` iken `/health` 500 döndürmesi sağlandı (`TG-CFG-05`), `Trash` ve `ParticipantActions` yetkileri sertleştirildi, statik varlıklara `nosniff` eklendi.

---

## 2. Sahibinin Yapması Gerekenler (Sıralı Liste)

Aşağıdaki adımlar dış servis erişimi, repo/sunucu yönetici yetkisi veya fiziksel mobil cihaz gerektirdiği için yalnızca proje sahibi tarafından uygulanabilir:

### Adım 1 — Dal birleştirme ve ilk CI çalıştırması
1. `feat/yeni-yapi` dalını gözden geçirip `origin`'e push edin ve `main` dalına PR açın (`ci.yml` ve `security.yml` iş akışlarının ilk kez yeşil geçmesini bekleyin).

### Adım 2 — GitHub depo ayarları, ruleset'ler ve ortamlar ([github-kurulum.md](github-kurulum.md))
`gh auth status` ile yönetici oturumunu doğruladıktan sonra:
1. Squash merge ve iş akışı izinlerini uygulayın ([github-kurulum.md](github-kurulum.md) §1):
   ```sh
   REPO=ergousha/aykuttosun
   gh api -X PATCH "repos/$REPO" \
     -F allow_squash_merge=true -F allow_merge_commit=false -F allow_rebase_merge=false \
     -f squash_merge_commit_title=PR_TITLE -f squash_merge_commit_message=PR_BODY \
     -F delete_branch_on_merge=true -F allow_auto_merge=false -F allow_update_branch=true
   gh api -X PUT "repos/$REPO/actions/permissions/workflow" \
     -f default_workflow_permissions=read -F can_approve_pull_request_reviews=false
   gh api -X PUT "repos/$REPO/actions/permissions" -F enabled=true -f allowed_actions=all -F sha_pinning_required=true
   ```
2. Güvenlik taramalarını ve Dependabot'u açın ([github-kurulum.md](github-kurulum.md) §2):
   ```sh
   gh api -X PUT "repos/$REPO/vulnerability-alerts"
   gh api -X PUT "repos/$REPO/automated-security-fixes"
   gh label create dast -R "$REPO" --color B60205 --description "PR'da OWASP ZAP taramasını çalıştır"
   ```
3. `.github/rulesets/*.json` kurallarını uygulayın ([github-kurulum.md](github-kurulum.md) §3):
   ```sh
   for f in .github/rulesets/*.json; do
     gh api -X POST "repos/$REPO/rulesets" --input "$f" --jq '"\(.id)  \(.name)"'
   done
   ```
4. `staging` ve `production` ortamlarını, değişkenleri (`SITE_URL`) ve gizli bilgileri (`TEMEL_KIMLIK`, `DEPLOY_KEY`) oluşturun ([github-kurulum.md](github-kurulum.md) §4–5).
5. `git push origin HEAD:main` ve `git push origin HEAD:staging` denemelerinin reddedildiğini doğrulayın ([github-kurulum.md](github-kurulum.md) §6).

### Adım 3 — Hostinger hazırlık (`staging.aykuttosun.org`) ve üretim kurulumu ([gecis.md](gecis.md))
1. Mevcut üretim `phpinfo()` çıktısındaki tam `disable_functions` listesini alın ve gerekirse `docker/php/app.ini` dosyasını onunla eşitleyin ([gecis.md](gecis.md) §0).
2. hPanel'de `staging.aykuttosun.org` alt alan adını, SSL/HTTPS yönlendirmesini, parola korumasını (`.env`'de `APP_ENV=staging`), ayrı veritabanı/kullanıcıyı (Remote MySQL kapalı, `utf8mb4_unicode_ci`) ve §5 PHP 8.5 ayarlarını uygulayın ([gecis.md](gecis.md) §1–5).
3. `public_html` üst dizinine `.env` (`chmod 600`) ve boş `app-data/` yerleştirin; hPanel Git bağlantısında salt okunur deploy anahtarını GitHub'a ekleyin ve webhook'u açın ([gecis.md](gecis.md) §6).
4. Her dakika çalışacak tek cron işini tanımlayın ([gecis.md](gecis.md) §7):
   ```sh
   /usr/bin/php /home/<kullanıcı>/domains/<alan>/public_html/artisan schedule:run
   ```
5. Hazırlıkta ilk deploy sonrası ([gecis.md](gecis.md) §8–8a):
   - `/health` ve `@duman` sonucunu doğrulayın.
   - `php artisan db:seed --force` çalıştırın.
   - `php artisan yonetici:olustur` ile ilk yönetici hesabını oluşturun ve ilk girişte `Profil → Doğrulama uygulaması → Kur` üzerinden **TOTP iki adımlı doğrulamayı** kurup 8 kurtarma kodunu parola yöneticisinde saklayın (`K-B1-07`).
   - `aktar:hepsi` ve `aktar:adresler` ile veri aktarımını hazırlıkta doğrulayın.

### Adım 4 — Cloudflare Turnstile parçacığının hazırlıkta tek seferlik denenmesi ([gecis.md](gecis.md) §12, `K-D1-04`)
1. Cloudflare panelinde Turnstile widget'ı oluşturun (`aykuttosun.org` ve `staging.aykuttosun.org`, "Managed" kipi) ve anahtarları `.env` içine (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`) yazın (`php artisan config:cache`).
2. `Site › Sayfalar` üzerinden `Aydınlatma Metni` sayfasını hukuki metinle tamamlayıp yayınlayın.
3. Hazırlıkta `/etkinlik/<kisa-ad>/katilim` sayfasını gerçek tarayıcıda açıp doğrulama kutusunun göründüğünü, konsolda CSP ihlali olmadığını ve form gönderiminin başarıyla tamamlandığını bir kez doğrulayın.

### Adım 5 — Geçiş günü, Meta WhatsApp Business ve ücret kontrolü ([gecis.md](gecis.md) §9, §12)
1. Geçişten 24 saat önce `legacy` dalında içeriği dondurun; `bin/legacy-snapshot` çalıştırıp `public_html` ve `public/media` dosya sayısını kaydedin (`find public_html/public/media -type f ! -name .htaccess | wc -l`).
2. Üretim veritabanı, `.env`, `app-data/`, cron ve `deploy.yml` üretim onayı ile geçişi tamamlayın; `php artisan db:seed --force`, `yonetici:olustur`, `aktar:hepsi`, `aktar:adresler` ve canlı `/health` + `@duman` kontrollerini çalıştırın.
3. **WhatsApp Business (Meta) — yalnızca üretim ([gecis.md](gecis.md) §12):**
   - Meta Business doğrulaması, kalıcı sistem kullanıcısı erişim anahtarı, `Site › WhatsApp Ayarları` girişi ("Bağlantıyı sına"), webhook doğrulaması (`https://aykuttosun.org/whatsapp/webhook`, `messages` aboneliği) ve `tr` dilindeki 5 mesaj şablonunun Meta onayı.
   - **Ücret kontrolü (TG §12 açık konusu):** Meta şablon mesajlarının güncel ücret tarifesini kontrol edin; varsayılan kapalı başlayan `"WhatsApp gönderimi açık"` anahtarını yalnızca onay ve ücret teyidinden sonra açın ve tek bir test etkinliğinde kendi numaranızla `Okundu` durumunu doğrulayın.

### Adım 6 — Mobil PWA ve canlı Lighthouse doğrulaması
1. **Gerçek cihazlarda PWA:** iPhone Safari (Ana Ekrana Ekle) ve Android Chrome'da uygulamayı kurun; bir makale/risale ve `/sozler` sayfasını açtıktan sonra uçak modunda çevrimdışı okunduğunu elle doğrulayın.
2. **Canlı Lighthouse ve gece kontrolleri:** GitHub depo değişkeni `PRODUCTION_URL=https://aykuttosun.org` tanımlayın ve `nightly.yml` (Lighthouse, kırık bağlantılar, güvenlik başlıkları) iş akışının yeşil çalıştığını doğrulayın:
   ```sh
   gh variable set PRODUCTION_URL -R ergousha/aykuttosun --body https://aykuttosun.org
   ```

---

## 3. Açık Teknik Konuların Durumu

`docs/kararlar.md` ve `docs/uygulama-plani.md` §9'daki tüm açık konuların Dalga E sonundaki durumu:

### Dalga E içinde kapatılan konular

| Konu | Kaynak | Çözüm ve Kanıt |
|---|---|---|
| Yönetici ilk girişte TOTP kurulumu | `K-B1-07` | [gecis.md](gecis.md) §8'e ilk yönetici komutu (`php artisan yonetici:olustur`, `CreateAdminCommand`) ve ilk girişte TOTP kurulum adımı + 8 kurtarma kodunun saklanması eklendi (`CreateAdminCommandTest`, E4 geçiş provasında doğrulandı). |
| Eski `listen_counts` tablosunun kaldırılması | `K-DD-04`, `K-D3-02` | Çalışma zamanında referans olmadığı doğrulanarak `2026_11_26_120000_drop_listen_counts_table.php` eklendi, [uygulama-plani.md](uygulama-plani.md) §3/§5 güncellendi ve `ListenCountsRemovedTest` yazıldı (`K-EE-01`). |
| Üretimde `APP_DEBUG=true` iken `/health` 500 kontrolü | E1 (`K-E1-02`) | `SecurityServiceProvider` açılış `app.debug` değerini `security.debug_enabled` anahtarında korur; `HealthController` üretim/hazırlıkta `500` döner (`K-E2-01`, `HealthTest`). |

### Ürün / Sahip Kararı Gerektiren Açık Konular (Değiştirilmeden Bırakıldı)

| Konu | Kaynak | Durum | Seçenekler |
|---|---|---|---|
| Kurumsal logo ve simgelerin panelden yüklenmesi | `K-BE-08` | Depodaki `public/brand` ve `public/icons` dosyalarından seçim çalışır durumda; yeni logo dosyası yükleme kapalı. | **A (önerilen mevcut durum):** Kurumsal marka dosyaları sürüm denetiminde kalır (SVG güvenliği ve DB'siz 5xx sayfaları korunur). **B:** İleride panelden yeni PNG/WebP logo yükleme istenirse `BrandAsset` (`HasMedia`) sahip modeli + `MediaPicker` eklenir. |
| Yedek saklama süresi ve Hostinger disk kotası | `K-D3-04` | Son 14 günün tam `.tar` yedeği `app-data/backups/` altında tutulur (medya boyutu × 14). | **A:** Medya hacmi küçükken (şu an ~4–5 MB) 14 gün korunur. **B:** Ses/PDF arşivi birkaç GB'a büyürse saklama gün sayısının `OperationSettings` ayarına alınması veya yalnızca medyanın artımlı yedeklenmesi tercih edilir. |
| `tefekkurdenizi.com` otomatik eşitlemesinin geleceği | [uygulama-plani.md](uygulama-plani.md) §9 | İlk veri aktarımı (`aktar:hepsi`) tamamlandı; `.github/workflows/sync-tefekkurdenizi.yml` geçişe kadar `legacy` dalını günceller. | **A (varsayılan plan):** Geçişten sonra günlük âyet/hadis/söz yeni panelden girilir ve `sync-tefekkurdenizi.yml` kapatılır. **B:** Otomatik eşitlemenin sürmesi istenirse yeni yapıda zamanlanmış bir Artisan komutu olarak ayrı geliştirilir. |
| WhatsApp mesaj ücreti | TG §12, [uygulama-plani.md](uygulama-plani.md) §9 | `whatsapp.enabled` ayarı varsayılan kapalıdır; sistem ücretsiz gönderim yapmaz. | Üretimde açılmadan önce Meta güncel şablon mesaj tarifesi sahip tarafından kontrol edilip bütçe kararı verilir. |
| Cloudflare Turnstile hazırlık denemesi | `K-D1-04`, [gecis.md](gecis.md) §12 | Gerçek Cloudflare widget'ı test kuralı (`TG-TST-06`) gereği yerelde çağrılmadı; `AllowBotChallenge` CSP ve doğrulama mantığı testli. | Sahibi hazırlık ortamında Turnstile anahtarlarıyla gerçek tarayıcıda bir kez gönderim dener. |
