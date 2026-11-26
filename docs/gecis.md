# Geçiş kontrol listesi (Hostinger)

Hostinger tarafında **elle** yapılan adımlar (TG-MIG-02, [uygulama planı §9](uygulama-plani.md)). Bu dosya bir
iskelettir: her dalga kendi adımlarını ekler, prova sırasında güncellenir. Kutular işaretlenerek ilerlenir.
GitHub tarafı (dal kuralları, ortamlar, deploy anahtarı) [github-kurulum.md](github-kurulum.md)'dedir.

Kısaltmalar: `<kullanıcı>` Hostinger hesap kullanıcısı, `<alan>` `aykuttosun.org` veya
`staging.aykuttosun.org`.

## 0. Ön koşullar

- [ ] [github-kurulum.md](github-kurulum.md) bölüm 1–5 uygulandı (ruleset'ler, `staging`/`production`
      ortamları, deploy anahtarı, `SITE_URL` değişkenleri).
- [ ] `main`'de ci.yml ve security.yml yeşil; deploy.yml en az bir kez `paket` işine kadar çalıştı.
- [ ] Hostinger `phpinfo()` çıktısındaki `disable_functions` listesi alındı ve `docker/php/app.ini`'deki asgari
      liste onunla değiştirildi (K-A1-01).

## 1. Dizin düzeni (her iki ortam, TG §3.3, TG-ENV-09)

Uygulama kodu `public_html`'dedir; gizli bilgiler ve kalıcı veriler onun **dışında**, bir üst dizindedir:

```
/home/<kullanıcı>/domains/<alan>/
├── .env          chmod 600; Git dışında (TG-CFG-02)
├── app-data/     storage + config/route önbelleği + günlükler + yedekler (TG-CFG-04)
└── public_html/  Hostinger'ın staging veya production dalını çektiği dizin
```

- [ ] `app-data/` dizini oluşturuldu (boş olması yeterli; uygulama açılışta iskeleti kurar, K-AD-03).
- [ ] `.env` dosyası oluşturuldu, izinleri `600` (bölüm 4).
- [ ] `public_html/public/media/` sunucuda kalıcıdır; Git'te izlenmez (TG-CI-09). Dal değiştirmeden önce ve
      sonra medya dosya sayısı karşılaştırılır (TG-MIG-01; `.htaccess` hariç tutularak manifestteki
      `media.count` ile birebir eşleşir):
      `find public_html/public/media -type f ! -name .htaccess | wc -l`

## 2. Hazırlık ortamı: staging.aykuttosun.org (TG §11 adım 3)

- [ ] hPanel → Alan Adları → Alt alan adı: `staging.aykuttosun.org` (kendi dizini).
- [ ] SSL sertifikası etkin; HTTP → HTTPS yönlendirmesi açık.
- [ ] Parola koruması (hPanel → Gelişmiş → Parola Korumalı Dizinler); kullanıcı adı ve parola GitHub'da
      `staging` ortamının `TEMEL_KIMLIK` gizli bilgisi olarak saklanır (`kullanıcı:parola`).
- [ ] Arama motorlarına kapalı: `.env`'de `APP_ENV=staging`; uygulama `X-Robots-Tag: noindex` gönderir
      (Dalga B1/B3).
- [ ] Gerçek katılımcı verisi yok; WhatsApp yalnızca mock (TG-CFG-10). Hazırlıkta giden adres listesinde Meta yoktur
      (K-D2-03): ayar yanlışlıkla Meta'yı gösterse bile mesaj çıkmaz.

## 3. Veritabanları (TG-CFG-07)

Her ortam için ayrı veritabanı ve ayrı kullanıcı (hPanel → Veritabanları → MySQL):

- [ ] Üretim: veritabanı + kullanıcı; yetkiler yalnızca SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX,
      DROP, REFERENCES.
- [ ] Hazırlık: ayrı veritabanı + ayrı kullanıcı, aynı yetkiler; üretim parolası kullanılmaz.
- [ ] Remote MySQL kapalı.
- [ ] Karakter kümesi `utf8mb4`, karşılaştırma `utf8mb4_unicode_ci` (TG-DB-01).

## 4. `.env` (her ortamın kendi dosyası, TG-CFG-01/02/05/10)

`.env.example`'daki anahtarlar doldurulur. Zorunlu farklar:

```dotenv
APP_ENV=production            # hazırlıkta: staging
APP_DEBUG=false               # true ise /health 500 döner ve deploy başarısız sayılır (TG-CFG-05)
APP_KEY=                      # her ortamda AYRI: php artisan key:generate --show çıktısı
APP_URL=https://aykuttosun.org
LOG_CHANNEL=daily
DB_HOST=localhost
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
SESSION_DRIVER=database
CACHE_STORE=file
# Hız sınırı sayaçları her zaman veritabanında (cache tablosu, atomik artırma; K-DD-01). CACHE_LIMITER_STORE yazılmaz.
QUEUE_CONNECTION=database
MAIL_MAILER=smtp
# Bot doğrulaması (bölüm 12): Cloudflare Turnstile anahtarları; boşsa form doğrulamayı geçemez (kapalı başarısız).
TURNSTILE_SITE_KEY=...
TURNSTILE_SECRET_KEY=...
# WhatsApp (bölüm 12): tercihen panelden (Site › WhatsApp Ayarları, veritabanında şifreli) girilir; buradakiler yalnızca
# panel boşsa kullanılır. WHATSAPP_GRAPH_BASE_URL üretimde boş bırakılır (https://graph.facebook.com).
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_BUSINESS_ACCOUNT_ID=
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_APP_SECRET=
WHATSAPP_WEBHOOK_VERIFY_TOKEN=
```

- [ ] `chmod 600 /home/<kullanıcı>/domains/<alan>/.env`
- [ ] `public_html` içinde `.env` **yok** (uygulama üst dizindekini okur, K-A1-05).

## 5. hPanel PHP ayarları (TG §3.2)

hPanel → Gelişmiş → PHP Yapılandırması (`.user.ini` sunucuda kapalıdır). Her iki ortamda:

| Direktif | Hedef |
|---|---|
| PHP sürümü | 8.5 (8.5.13) |
| display_errors | Off |
| log_errors | On |
| expose_php | Off (değiştirilemezse `.htaccess` X-Powered-By'ı kaldırır) |
| memory_limit | 256M |
| max_execution_time | 60 |
| max_input_time | 120 |
| upload_max_filesize | 64M |
| post_max_size | 72M |
| allow_url_fopen | Off |
| date.timezone | UTC |
| session.cookie_secure | On |
| session.cookie_httponly | On |
| session.cookie_samesite | Lax |
| session.use_strict_mode | On |
| opcache.validate_timestamps | On |
| opcache.max_accelerated_files | 20000 (değiştirilebiliyorsa) |

- [ ] Eklentiler yüklü: pdo_mysql, mbstring, intl, openssl, curl, fileinfo, imagick, gd, exif, zip, dom, xml,
      bcmath (TG-ENV-05).

## 6. Git bağlantısı

- [ ] hPanel → Gelişmiş → Git: depo `git@github.com:ergousha/aykuttosun.git`; hPanel'in verdiği **salt okunur**
      SSH anahtarı GitHub'a deploy anahtarı olarak eklenir (yazma izni verilmez).
- [ ] Hazırlık: dal `staging`, dizin `domains/staging.aykuttosun.org/public_html`.
- [ ] Üretim (geçiş günü, bölüm 9): dal `production`, dizin `domains/aykuttosun.org/public_html`. Geçişe kadar
      üretim `legacy` dalındadır.
- [ ] Otomatik deploy (webhook) açık: GitHub'da dal güncellenince Hostinger çeker.

## 7. Tek cron işi (TG-ENV-10)

Her iki ortamda, hPanel → Gelişmiş → Cron İşleri → "Özel", aralık "Her dakika (*)":

```
/usr/bin/php /home/<kullanıcı>/domains/<alan>/public_html/artisan schedule:run
```

Başka cron işi eklenmez. Zamanlayıcı her dakika:

1. **Deploy sonrası adımlar** (`post-deploy`, `App\Support\Deployment\PostDeploy`): `public_html/RELEASE`
   içeriği son uygulanan sürümden farklıysa bakım modu (503 sayfası) → `app:prepare-directories` → `migrate
   --force` → config/route/view önbelleği → tam sayfa önbelleği geçersiz → bakım modu kapalı. Hepsi aynı PHP
   sürecinde; `exec` gerekmez. Uygulanan sürüm `app-data/app/private/deploy/release-state.json`'dadır.
2. **Kuyruk** (`queue-work`): en çok 50 sn, kuyruk boşalana kadar.
3. **Yedek** (`backup`, her dakika): süren yedeği ilerletir; İstanbul 03:00'ten sonra günün yedeğini başlatır
   (bölüm 11). **Çöp kutusu temizliği** (`trash-purge`, saatte bir).
4. **WhatsApp:** zamanlanmış gönderimler (`whatsapp-scheduled-sends`, her dakika, kuyruktan önce) ve eski webhook
   kayıtlarının temizliği (`whatsapp-prune-webhooks`, günde bir).
5. **Katılımcı anonimleştirme** (`participant-anonymization`, İstanbul 03:15): son etkinliğinden
   `participants.anonymize_after_months` ay (varsayılan 12) geçen kişilerin adı, telefonu, e-postası silinir.

Her adlı işin son çalışması Özet ekranındaki "Bakım" kutusunda ve `scheduled_task_runs` tablosundadır.

Elle tetikleme veya hata sonrası (SSH): `php public_html/artisan app:post-deploy` (zorlamak için `--force`).
Günlük: `app-data/logs/`. Hata olursa site bakım modunda bırakılmaz; ayrıntı için
[kararlar.md K-B4-04](kararlar.md).

## 8. İlk deploy (hazırlık)

- [ ] `main`'e bir merge (veya deploy.yml → "Run workflow"). `staging` dalı iş akışı tarafından oluşturulur.
- [ ] Hostinger `staging` dalını çekti (`public_html/RELEASE` = commit kimliği).
- [ ] Bir dakika içinde cron deploy sonrası adımları uyguladı: `app-data/app/private/deploy/release-state.json`
      içinde `applied` = commit kimliği.
- [ ] `https://staging.aykuttosun.org/health` commit kimliğini, veritabanı bağlantısını ve "bekleyen migration
      yok" bilgisini gösteriyor (TG-ENV-06).
- [ ] Gizli yollar 403/404 (TG-ENV-07): deploy.yml'deki `@duman` senaryoları geçti
      (`tests/senaryolar/guvenlik/gizli-yollar.feature`).
- [ ] İlk yönetici hesabı oluşturuldu (üretim paketinde `laravel/tinker` yoktur; SSH ile `public_html` içinde):
      `php artisan yonetici:olustur` (veya `--ad=… --eposta=… --parola=…`). Parola politikası
      (`Password::default()`), etkin durum ve `admin` rolü otomatik uygulanır.
- [ ] **İlk girişte iki adımlı doğrulama (K-B1-07):** Yönetici panele giriş yaptıktan sonra
      `Profil → Doğrulama uygulaması → Kur` ile TOTP kurulumunu yapar ve üretilen 8 kurtarma kodunu parola
      yöneticisinde saklar.

## 8a. Veri aktarımı ve provası (TG §11 adım 4–5, TG-DB-12)

Eski sitenin verisi Artisan komutlarıyla aktarılır ([kararlar.md K-D4-…](kararlar.md)). Komutlar tekrar
çalıştırılabilir: ikinci çalıştırma kopya üretmez, panelde düzenlenmiş kayda `--force` olmadan dokunmaz. Kaynak,
depodaki `database/legacy/data.js` ve `risaleler.js`'tir; sunucuda node veya git gerekmez.

**Geliştirme makinesinde (her prova ve geçişten önce):**

- [ ] `bin/legacy-snapshot` — `origin/legacy`'den güncel `data.js`, `risaleler.js`, eski dosya listesi ve sadakat
      testinin örnek sayfaları. `git diff` gözden geçirilir; `make test` yeşil (sadakat ve adres testleri gerçek
      veriyle koşar), `bin/artisan aktar:adresler --yaz=docs/eski-adresler.md` raporu yeniler. Commit → `main` → staging.
- [ ] Medya dosyaları için iki yoldan biri:
      - **Sunucu indirsin:** hazırlığın `.env`'ine aktarım süresince
        `OUTBOUND_ALLOWLIST_EXTRA=static.wixstatic.com,www.tefekkurdenizi.com` eklenir, `php artisan config:cache`.
      - **Çevrimdışı:** geliştirme makinesinde `bin/artisan aktar:medya-indir --medya-dizini=/tmp/aktarim-medya`
        (yerel `.env`'de aynı izin satırıyla); 11 dosya hPanel Dosya Yöneticisi ile sunucuda
        `app-data/app/private/aktarim/medya/` dizinine yüklenir (dosya adları değiştirilmez).

**Hazırlıkta (SSH, `cd ~/domains/staging.aykuttosun.org/public_html`):**

- [ ] `php artisan db:seed --force` — aktarımdan ÖNCE, boş veritabanında bir kez (tekrar çalıştırmak zararsızdır):
      roller, ayarlar, menüler (üst menü ve alt bilgi), WhatsApp rıza metni, taslak Aydınlatma Metni sayfası, operasyon
      varsayılanları. Modül tohumları ortamı denetler: örnek içerik (yazılar, şiirler, örnek etkinlikler), geliştirme
      kullanıcıları ve WhatsApp şablonları yalnızca yerelde kurulur (K-A2-16, K-D2-10). Atlanırsa site menüsüz açılır
      (K-DD-07).
- [ ] `php artisan aktar:hepsi --indir --rapor=../app-data/aktarim-raporu.md` (çevrimdışı yolda `--indir` olmadan).
      Tablodaki her satır **TAMAM**, son satır "Kaynak ve hedef kayıt sayıları tür bazında eşit; içerik ve biçim
      denetimleri geçti.", çıkış kodu 0. Beklenen sayılar: medya 26, ayar 3, iletişim kanalı 10, sayfa 3, âyet 1,
      hadis 1, söz 55, takvim 1, sohbet serisi 4, külliyat serisi 2, eser 4, makale 6, deneme 10, şiir 12, etkinlik 9,
      vitrin 3 (ana sayfa Okuma Köşesi: eski ana sayfanın ilk makale, deneme ve şiiri; yalnızca ilk aktarımda ve Okuma
      Köşesi boşsa yazılır, K-DD-05) (eski veri değiştiyse rapordaki "Kaynak" sütunu esastır).
- [ ] HATA varsa: rapordaki hata satırı giderilir (eksik medya dosyası, çöp kutusundaki kayıt → `--force`, kaynakta
      bozuk satır → legacy dalında düzeltip yeniden eşitleme) ve komut **sayılar eşitlenene kadar** yeniden çalıştırılır.
      "panelde düzenlenmiş" uyarısı provada beklenmez; görülürse kayıt incelenir.
- [ ] `php artisan aktar:adresler` — 103 eski adresin hepsi TAMAM (`/etkinlikler` dahil). İstenirse
      `--csv=../app-data/eski-adresler.csv`.
- [ ] Göz kontrolü (iki görünüm, açık/koyu): ana sayfa, `/aykut-tosun` (portre), `/kitaplar` (kapaklar), bir risale
      (içindekiler, alıntı kutuları, PDF düğmesi), Arapça ve dipnotlu makale
      (`/makale/allahin-rahmetinden-umit-kesilir-mi`, PDF düğmesi), bir şiir (imza), `/sozler`, `/iletisim`,
      `/sohbet/mesnevi` eski sitedeki karşılığıyla yan yana.
- [ ] İkinci çalıştırma: `php artisan aktar:hepsi --indir` → her türde yalnızca "Değişmeyen" (idempotentlik).
- [ ] `OUTBOUND_ALLOWLIST_EXTRA` satırı `.env`'den kaldırılır, `php artisan config:cache`. Aktarım dizini
      (`app-data/app/private/aktarim/medya/`) silinebilir; dosyalar artık medya kütüphanesindedir.
- [ ] Rapor (`aktarim-raporu.md`) prova kaydı olarak saklanır. Denetim yalnızca okuma ile tekrar edilebilir:
      `php artisan aktar:rapor`.

## 9. Geçiş günü (TG §11 adım 7–9)

- [ ] 24 saat önce `legacy` dalında içerik dondurma.
- [ ] `public_html` ve dosyaların tam yedeği indirildi; `public/media` dosya sayısı not edildi (TG-MIG-01).
- [ ] Üretim veritabanı ve `.env` hazır (bölüm 3–4), `app-data/` oluşturuldu.
- [ ] `public_html` boşaltıldı; hPanel Git ayarı `production` dalına çevrildi.
- [ ] Cron eklendi (bölüm 7).
- [ ] deploy.yml üretim onayı verildi; `production` dalı yazıldı, `main` etiketlendi (vYYYY.AA.GG-N).
- [ ] İçerik dondurulduktan sonra alınan son `bin/legacy-snapshot` üretim sürümündedir (§8a).
- [ ] Tohum üretimde çalıştırıldı: `php artisan db:seed --force` (aktarımdan önce; menüler, rıza metni, taslak
      Aydınlatma Metni; örnek içerik kurulmaz, K-DD-07).
- [ ] Veri aktarımı üretimde çalıştırıldı (TG-DB-12): §8a'daki "Hazırlıkta" adımları üretim dizininde
      (`~/domains/aykuttosun.org/public_html`); `aktar:hepsi` ve `aktar:adresler` başarılı, rapor saklandı,
      `OUTBOUND_ALLOWLIST_EXTRA` kaldırıldı. Üst menüde Ana Sayfa, Sohbetler … bağlantıları görünüyor.
- [ ] `/health` ve `@duman` senaryoları canlı sitede geçti.
- [ ] `PRODUCTION_URL` depo değişkeni tanımlandı (nightly.yml canlı site denetimleri).

## 10. Geri dönüş (TG §11 adım 9)

- [ ] Duman testi geçmezse hPanel Git ayarı tekrar `legacy` dalına çevrilir; yeni veritabanı silinmez, sorun
      hazırlıkta giderilir.
- [ ] Kod geri alma: `main`'de revert PR'ı veya deploy.yml'i önceki etiketle elle çalıştırma
      (`surum: v2026.11.24-1`). Migration'lar geri alınmaz (TG-DB-02).

## 11. Yedek ve geri yükleme (TG-DB-11, [kararlar.md K-D3-04](kararlar.md))

Yedek her gece 03:00'te (İstanbul) kendiliğinden alınır: `app-data/backups/aykuttosun-yedek-YYYY-AA-GG-SSddss.tar`
(veritabanı dökümü `veritabani.sql.gz`, medya `medya/…`, `manifest.json`). Son 14 gün sunucuda kalır. Sunucu dışı
kopya, Admin'in panelden indirdiği dosyadır.

- [ ] **Haftalık:** Yönetim › Yedekler → en yeni yedeğin "İndir"i; dosya kişisel bilgisayarda/harici diskte saklanır.
      Son indirme 7 günden eskiyse Özet ve Yedekler ekranı uyarır.
- [ ] **APP_KEY** sunucudaki `.env`'den alınıp parola yöneticisinde saklandı (yedekte yoktur; şifreli alanlar —
      Zoom, WhatsApp anahtarları — yalnızca bu anahtarla çözülür).
- [ ] Geçiş günü ve her dal/depo ayarı değişikliğinden önce (TG-MIG-01): Yedekler → "Şimdi yedek al" → indir.

**Aylık yerel geri yükleme denemesi** (TG §12 kabul kriteri): indirilen dosyayla geliştirici makinesinde

```sh
bin/yedek-dene ~/Downloads/aykuttosun-yedek-2026-11-25-030000.tar
```

Betik geçici `geri_yukleme_denemesi` veritabanını kurar, `yedek:geri-yukle` ile veritabanını ve medyayı açar,
tablo satır sayılarını ve medya dosya sayısını manifestle karşılaştırır, sonra her şeyi siler. Şifreli alanların
yerelde okunamaması beklenir.

- [ ] Deneme günlüğü: tarih · yedek adı · sonuç · deneyen

**Sunucuda gerçek geri yükleme** (felaket durumu):

1. [ ] Site bakım moduna alınır: `php public_html/artisan down`.
2. [ ] Yedek dosyası `app-data/backups/` altına konur (yoksa SFTP ile yüklenir).
3. [ ] Veritabanı: `php public_html/artisan yedek:geri-yukle ../app-data/backups/<ad>.tar --veritabani=<üretim_db> --bosalt --zorla`
       (tablolar silinip yedektekiyle kurulur; sonunda manifest doğrulaması; uygulama önbelleği temizlenir).
4. [ ] Medya gerekiyorsa önce geçici dizine açılır ve karşılaştırılarak taşınır:
       `… --medya=../app-data/geri-medya`, ardından `public_html/public/media` ile değiştirilir; dosya sayısı
       manifestteki `media.count` ile karşılaştırılır (`public/media/.htaccess` bu sayıya dahil değildir;
       eksikse `php public_html/artisan app:prepare-directories` yeniden yazar).
5. [ ] `php public_html/artisan up`; `/health` ve `@duman` senaryoları.

## 12. Etkinlik formu, bot doğrulaması ve WhatsApp (Dalga D; [kararlar.md K-D1-04, K-D2-01..11](kararlar.md))

**Katılım talebi formunun açılması** (her ortamda):

- [ ] Site › Sayfalar → "Aydınlatma Metni" (`/sayfa/aydinlatma-metni`) hukuki metinle tamamlandı ve **yayınlandı**.
      Yayında değilken bütün etkinlik formları kapalıdır (K-D1-04); tohum bu sayfayı yerel dışında taslak oluşturur.
- [ ] Etkinlikler › Onay Metinleri: `v1` onay kutusu metni gözden geçirildi; değişecekse Admin yeni sürüm yayınlar
      (eski sürümle verilmiş rızalar kayıtta kalır).
- [ ] Etkinlikler › Etkinlik Ayarları: varsayılan kontenjan, onay biçimi, boş liste mesajı, saklama süresi (ay).

**Cloudflare Turnstile** (form sayfasındaki bot doğrulaması):

- [ ] Cloudflare panelinde Turnstile → "Add widget": alan adları `aykuttosun.org` (ve hazırlık için
      `staging.aykuttosun.org`), mod "Managed". Site anahtarı ve gizli anahtar `.env`'e (`TURNSTILE_SITE_KEY`,
      `TURNSTILE_SECRET_KEY`; bölüm 4). Üretimde `TURNSTILE_DRIVER=fake` yok sayılır (her zaman Cloudflare); anahtar
      yoksa doğrulama başarısız olur. Üretim dışında anahtar verilmezse Cloudflare'in her zaman geçen deneme
      anahtarları kullanılır.
- [ ] CSP'ye `https://challenges.cloudflare.com` yalnızca `/etkinlik/{kısa-ad}/katilim` sayfasında eklenir; giden
      istek listesinde `challenges.cloudflare.com` vardır (`config/services.php`).
- [ ] **Hazırlıkta bir kez gerçek tarayıcıyla denendi:** form sayfasında doğrulama kutusu görünür, konsolda CSP
      ihlali yok, gönderim "Katılım talebiniz alınmıştır" ile biter (testler Cloudflare'i çağırmaz; bu adım yalnızca
      elle yapılır).

**WhatsApp Business (Meta) — yalnızca üretim:**

- [ ] Meta Business hesabı doğrulandı; developers.facebook.com'da "Business" türünde uygulama, WhatsApp ürünü eklendi;
      gönderici telefon numarası kayıtlı ve doğrulandı.
- [ ] Kalıcı erişim anahtarı: Business ayarları → Sistem kullanıcıları → yönetici sistem kullanıcısı →
      `whatsapp_business_messaging` ve `whatsapp_business_management` izinleriyle süresiz anahtar.
- [ ] Panel → Site › WhatsApp Ayarları (yalnızca Admin): telefon numarası kimliği (Phone number ID), işletme hesabı
      kimliği (WABA ID), erişim anahtarı, uygulama gizli anahtarı (App secret), webhook doğrulama anahtarı (rastgele,
      en az 32 karakter), API sürümü. Anahtarlar veritabanında şifrelidir (APP_KEY ile; bölüm 11). "Bağlantıyı sına"
      başarılı.
- [ ] Meta uygulaması → WhatsApp → Yapılandırma → Webhook: geri çağırma adresi
      `https://aykuttosun.org/whatsapp/webhook`, doğrulama anahtarı paneldekiyle aynı; "Doğrula ve kaydet" (uygulama
      `hub.challenge`'ı döner). Alan aboneliği: **messages**. Bildirimler `X-Hub-Signature-256` ile imzalıdır;
      imzasız veya yanlış imzalı istek 403 alır.
- [ ] WhatsApp Manager → Mesaj şablonları: paneldeki Etkinlikler › Mesaj Şablonları'ndaki her şablon aynı **Meta
      adıyla**, dil `tr`, aynı değişken sırasıyla oluşturuldu ve Meta onayından geçti (Zoom bağlantısı, hatırlatma,
      başvuru onayı, değişiklik, iptal). Onaysız şablonla gönderim Meta hatasıyla "İletilemedi" olur.
- [ ] Panelde "WhatsApp gönderimi açık" anahtarı açıldı (varsayılan kapalı; ücretli gönderim, TG §12). İlk gönderim
      kendi numaramıza (test etkinliği, onaylı tek başvuru) yapıldı; Etkinlikler › WhatsApp Gönderimi'nde durum
      "Okundu"ya ulaştı.
- [ ] Hazırlık ortamında Meta ayarı girilmez; gerekirse taklit adresi `OUTBOUND_ALLOWLIST_EXTRA` ile verilir (K-D2-03).

