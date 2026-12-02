# Aykut Tosun Web Sitesi ve CMS – Teknik Gereksinim Dokümanı

Nov 22, 2026 · @Ergin Akin

## 1. Amaç ve kapsam

Bu doküman, İş Gereksinimleri Dokümanı V1.0'da (20-11-2026) tanımlanan aykuttosun.org sitesi ve özel yönetim panelinin **nasıl** inşa, test ve yayın edileceğini tanımlar. İş gereksinimleri “ne” sorusunu yanıtlar; bu doküman teknolojiyi, ortamları, güvenliği, Git akışını, test stratejisini ve CI/CD hattını bağlayıcı kurallar olarak belirler.

Kapsam: PHP 8.5 uygulaması, MariaDB veritabanı, Hostinger barındırma (üretim ve hazırlık ortamı), GitHub deposu ve Actions iş akışları, yerel Docker ortamı. Kapsam dışı: görsel tasarım kararları, içerik metinleri ve WhatsApp Business hesabının ticari başvuru süreci.

Gereksinim kimlikleri TG-\<alan\>-\<no\> biçimindedir (örn. TG-SEC-03). “Zorunlu” ifadesi PR'ın merge edilebilmesi için karşılanması gereken koşulu belirtir.

## 2. Mimari genel bakış

Tek bir Laravel uygulaması hem ziyaretçi sitesini hem yönetim panelini sunar; çalışma zamanında MariaDB ve sunucu diski dışında altyapı bağımlılığı yoktur.


sistem mimarisi · 3 aktör, 3 uygulama parçası, veri katmanı

Uygulama parçalarının üçü de aynı kod tabanını ve aynı veritabanını kullanır; app-data ve .env fiziksel olarak public_html dizininin dışındadır.

| Katman | Seçim | Gerekçe |
|----|----|----|
| Çalışma zamanı | PHP 8.5 (sunucuda 8.5.13, CGI/FastCGI, OPcache açık) | Hostinger'daki mevcut sürüm |
| Uygulama çatısı | Laravel, PHP 8.5 destekli güncel ana sürüm (13.x) | Kimlik doğrulama, migration, kuyruk, zamanlayıcı, test altyapısı hazır |
| Yönetim paneli | Filament (Livewire tabanlı) | Türkçe, mobil uyumlu, role dayalı ekranlar; siteye özel menüler |
| Ziyaretçi sitesi | Blade + Alpine.js, Vite ile derleme, mevcut CSS korunur | Görsel kimlik birebir kalır; sunucu taraflı render hızlıdır |
| PWA | Service worker + web manifest | Uygulama olarak kurulum ve çevrimdışı okuma |
| Veritabanı | MariaDB 11.8, InnoDB, utf8mb4 | Sunucu sürümü 11.8.9-MariaDB |
| Kuyruk ve zamanlama | database kuyruk sürücüsü + hPanel cron (dakikada bir) | Paylaşımlı barındırmada sürekli çalışan süreç yok |
| Önbellek ve oturum | file önbellek, database oturum | Redis sunucusu varsayılmaz |
| Medya işleme | Imagick (yedek: GD), saf PHP PDF metin çıkarıcı | Sunucuda exec kapalı; harici komut çağrılamaz |
| Dış servisler | WhatsApp Business Cloud API, YouTube gömme, bot doğrulama (Turnstile), SMTP | İş gereksinimleri 4.6, 4.7 |

Barındırma ortamından gelen üç bağlayıcı kısıt:

- **TG-ARC-01** Çalışma zamanı kodu exec, shell_exec, system, passthru, proc_open, popen, symlink ve link fonksiyonlarına bağımlı olamaz; bunlar sunucuda hem web hem komut satırı (cron) PHP'sinde kapalıdır. Sonuç: storage:link kullanılmaz, zamanlanmış işler Schedule::call veya Schedule::job ile tanımlanır, yedekleme ve PDF işleme saf PHP kütüphaneleriyle yapılır.

- **TG-ARC-02** Sürekli çalışan işçi süreç yoktur. Kuyruk, cron tetiklemesiyle queue:work --stop-when-empty --max-time=50 olarak işlenir.

- **TG-ARC-03** Hostinger yalnızca git pull yapar. vendor/ ve derlenmiş ön yüz dosyaları CI tarafından üretilip production dalına yazılır (bkz. bölüm 10).

## 3. Ortamlar ve PHP yapılandırması

Dört ortam vardır ve dördü de aynı PHP ana sürümünü, aynı eklenti kümesini ve aynı veritabanı sürümünü kullanır.

| Ortam | Nerede | Veritabanı | Amaç |
|----|----|----|----|
| Yerel | Docker Compose | MariaDB 11.8 konteyneri | Geliştirme, testleri yerelde koşma |
| CI | GitHub Actions | MariaDB 11.8 servis konteyneri | Her PR'da lint, test, güvenlik taraması |
| Hazırlık (staging) | Hostinger, staging.aykuttosun.org | Ayrı veritabanı ve ayrı kullanıcı | Her merge'ün canlıdan önce denenmesi; veri aktarımı ve WhatsApp provaları |
| Üretim | Hostinger, aykuttosun.org | Üretim veritabanı | Canlı site |

### 3.1 Yerel Docker ortamı

- **TG-ENV-01** docker compose up tek komutla şu servisleri kaldırır: app (PHP 8.5 + Apache, .htaccess kuralları üretimle aynı), db (MariaDB 11.8), node (Vite), mailpit (e-posta yakalama), whatsapp-mock (WhatsApp API taklidi).

- **TG-ENV-02** db imajının sürümü Hostinger'daki sürüme, MariaDB 11.8'e sabitlenir; latest etiketi kullanılmaz.

- **TG-ENV-03** Yerel php.ini, üretimdeki disable_functions listesini aynen içerir. Böylece kapalı bir fonksiyona bağımlılık yerelde ve CI'da hata verir.

- **TG-ENV-04** Yerel veritabanı kimlik bilgileri yalnızca .env.example içindeki sahte değerlerdir; üretim verisi yerele kopyalanmaz. Geliştirme verisi seeder ile üretilir.

### 3.2 Hostinger PHP ayarları

Sunucuda .user.ini devre dışıdır (user_ini.filename boş); ayarlar hPanel PHP yapılandırmasından yapılır.

| Direktif | Mevcut | Hedef | Neden |
|----|----|----|----|
| display_errors | Off | Off | Hata ayrıntısı ziyaretçiye gösterilmez |
| log_errors | Off | On | PHP düzeyindeki hatalar kaydedilir |
| expose_php | On | Off | Sürüm ifşası; değiştirilemezse .htaccess ile X-Powered-By başlığı kaldırılır |
| memory_limit | 1024M | 256M | Hatalı bir isteğin sunucuyu tüketmesi önlenir |
| max_execution_time | 360 | 60 | Uzun işler kuyruğa alınır |
| max_input_time | 360 | 120 | Büyük dosya yüklemeleri için yeterli |
| upload_max_filesize | 1024M | 64M | En büyük dosya 50 MB; üzerine pay bırakılmıştır |
| post_max_size | 1024M | 72M | upload_max_filesize değerinden biraz büyük |
| allow_url_fopen | On | Off | SSRF yüzeyi; HTTP istekleri cURL ile yapılır |
| date.timezone | UTC | UTC | Veritabanı UTC tutar; gösterim Europe/Istanbul |
| session.cookie_secure | Off | On | Laravel oturum çerezi de aynı değerle ayarlanır |
| session.cookie_httponly | Off | On | Çerez JavaScript'ten okunamaz |
| session.cookie_samesite | boş | Lax | CSRF'e karşı ek katman |
| session.use_strict_mode | Off | On | Oturum sabitleme saldırısı önlenir |
| opcache.validate_timestamps | On | On | git pull sonrası yeni kod 2 sn içinde devreye girer |
| opcache.max_accelerated_files | 7963 | 20000 | Laravel + vendor/ dosya sayısı; değiştirilebiliyorsa |

- **TG-ENV-05** Gerekli eklentiler: pdo_mysql, mbstring, intl, openssl, curl, fileinfo, imagick, gd, exif, zip, dom, xml, bcmath. Hepsi sunucuda yüklüdür. Parola özeti için Argon2 desteği mevcuttur.

- **TG-ENV-06** /health uç noktası yayındaki sürümün commit kimliğini, veritabanı bağlantısını ve bekleyen migration olmadığını döndürür; gizli bilgi içermez.

### 3.3 Sunucu dizin düzeni

Uygulama kodu public_html içinde durur ama web'den yalnızca public/ içeriği erişilebilir; gizli bilgiler ve kalıcı veriler public_html dışındadır.

/home/\<kullanıcı\>/domains/aykuttosun.org/  
├── .env \# gizli bilgiler, chmod 600, Git dışında  
├── app-data/ \# storage, config/route önbelleği, günlükler, yedekler  
└── public_html/ \# Hostinger'ın 'production' dalını çektiği dizin  
├── .htaccess \# tüm istekleri public/ altına yönlendirir, gerisini reddeder  
├── app/ bootstrap/ config/ vendor/ ...  
└── public/  
├── index.php  
├── build/ \# CI'ın derlediği CSS/JS  
└── media/ \# yüklenen dosyalar, Git dışında

- **TG-ENV-07** .env, vendor/, storage/, bootstrap/cache/, .git/ ve composer.\* yollarına yapılan HTTP istekleri 403 veya 404 döner. Bu, her deploy sonrası duman testiyle doğrulanır.

- **TG-ENV-08** public/media/ altında PHP çalıştırılamaz (.htaccess ile betik işleyicisi kapatılır).

<!-- -->

- **TG-ENV-09** Hazırlık ortamı (staging.aykuttosun.org) aynı dizin düzenini alt alan adının kendi dizininde tekrarlar: ayrı .env, ayrı app-data/, ayrı veritabanı. Parola korumalıdır, arama motorlarına kapalıdır (noindex) ve gerçek katılımcı verisi içermez.

- **TG-ENV-10** Her iki ortamda hPanel Cron İşleri'nde “Her dakika (\*)” aralığıyla, “Özel” komut türünde tek bir iş tanımlanır: /usr/bin/php /home/\<kullanıcı\>/domains/\<alan adı\>/public_html/artisan schedule:run. Başka cron işi eklenmez; tüm zamanlama Laravel zamanlayıcısında tutulur.

## 4. Gizli bilgi ve yapılandırma yönetimi

Üretim veritabanı parolası yalnızca Hostinger sunucusundaki .env dosyasında bulunur; GitHub'da, CI'da ve geliştirici makinesinde hiçbir biçimde yer almaz. Deploy bir Git dalı üzerinden yapıldığı için CI'ın üretim veritabanına erişmesi gerekmez.

| Gizli bilgi | Yerel | CI | Üretim |
|----|----|----|----|
| DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD | .env (Docker sahte değerleri) | İş akışında tanımlı test değerleri | Sunucudaki .env |
| APP_KEY | Yerelde üretilir | Her koşuda üretilir | Sunucudaki .env |
| WhatsApp erişim anahtarı, uygulama sırrı, webhook doğrulama anahtarı | Mock değerleri | Mock değerleri | Sunucudaki .env |
| Bot doğrulama sırrı, SMTP parolası | Test anahtarları | Test anahtarları | Sunucudaki .env |
| production dalına yazma yetkisi | Yok | Yalnızca deploy iş akışına tanımlı deploy anahtarı; alternatif: GITHUB_TOKEN | Yok |

- **TG-CFG-01** Depoda yalnızca değerleri boş .env.example bulunur. .env ve türevleri .gitignore içindedir.

- **TG-CFG-02** Üretim .env dosyası public_html dizininin bir üstünde durur, izinleri 600'dür. Laravel bu yolu useEnvironmentPath ile okur.

- **TG-CFG-03** Kod içinde env() yalnızca config/ dosyalarında çağrılır; uygulama kodu config() kullanır.

- **TG-CFG-04** Yapılandırma önbelleği (config:cache çıktısı) public_html dışındaki app-data/ dizinine yazılır.

- **TG-CFG-05** Üretimde APP_ENV=production ve APP_DEBUG=false zorunludur. /health uç noktası APP_DEBUG=true ise 500 döner ve deploy başarısız sayılır.

- **TG-CFG-06** Gizli bilgi taraması üç katmanda yapılır: yerelde pre-commit kancası (gitleaks), her PR'da CI işi, depoda GitHub secret scanning ve push protection.

- **TG-CFG-07** Veritabanı kullanıcısı yalnızca uygulama veritabanında SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES yetkisine sahiptir. hPanel'de Remote MySQL kapalıdır.

- **TG-CFG-08** Sızıntı prosedürü: bir gizli bilgi commit'e girerse önce hPanel'den veya ilgili servisten değiştirilir, sonra sunucudaki .env güncellenir, en son Git geçmişi temizlenir. Yalnızca dosyayı silmek yeterli sayılmaz.

- **TG-CFG-09** Zoom bağlantısı, toplantı şifresi ve WhatsApp anahtarları gibi panelden girilen hassas alanlar veritabanında uygulama anahtarıyla şifreli saklanır (Laravel encrypted cast).

<!-- -->

- **TG-CFG-10** Hazırlık ortamının kendi .env dosyası, kendi APP_KEY değeri ve kendi veritabanı kullanıcısı vardır; üretimle hiçbir gizli bilgi paylaşılmaz. Hazırlık ortamı gerçek numaralara WhatsApp mesajı gönderemez; yalnızca WhatsApp mock'u kullanır.

## 5. Veritabanı

Şema yalnızca Laravel migration dosyalarıyla değişir; phpMyAdmin üzerinden elle şema değişikliği yapılmaz.

- **TG-DB-01** Tüm tablolar InnoDB, karakter kümesi utf8mb4, karşılaştırma utf8mb4_unicode_ci. Tarih alanları UTC saklanır.

- **TG-DB-02** Migration'lar geriye uyumlu yazılır (önce ekle, sonra kaldır). Kolon silme veya yeniden adlandırma iki ayrı sürüme bölünür; çünkü git pull ile migration arasında yeni kod eski şemayla kısa süre çalışır.

- **TG-DB-03** Her migration'ın down() metodu vardır; CI'da migrate:fresh, ardından migrate:rollback ve tekrar migrate koşulur.

- **TG-DB-04** İçerik tablolarında ortak alanlar: slug (benzersiz), status (taslak, zamanlanmış, yayında, arşiv), published_at, sort_order, deleted_at. Yayın görünürlüğü sorgu anında status ve published_at \<= şimdi koşuluyla belirlenir; zamanlanmış yayın cron'a bağlı değildir.

- **TG-DB-05** Sorgular Eloquent veya parametreli ifadelerle yazılır; ham SQL'e kullanıcı girdisi birleştirilmez.

- **TG-DB-06** Arama için her aranabilir kayıtta normalleştirilmiş search_text kolonu ve FULLTEXT indeks bulunur. Normalleştirme: Türkçe kurallarıyla küçük harfe çevirme (İ→i, I→ı) ve şapkalı harflerin sadeleştirilmesi (â→a, î→i, û→u). Aynı fonksiyon arama sorgusuna da uygulanır.

| Tablo grubu | Tablolar | İş gereksinimi |
|----|----|----|
| Kimlik ve denetim | users, roles, login_attempts, password_reset_tokens, sessions, audit_logs | 2 |
| Günlük hikmet | daily_verses, daily_hadiths, daily_quotes, home_showcase | 4.1 |
| Yazılı içerik | articles (tür: makale, deneme), poems, quotes, pages | 4.2, 4.3, 4.4, 4.8 |
| Külliyat | book_series, books, book_sections, book_blocks | 4.5 |
| Sohbetler | talk_series, platform_links | 4.6 |
| Etkinlikler | events, event_registrations, participants, blocked_numbers | 4.7.1, 4.7.2, 4.7.3 |
| Mesajlaşma | message_templates, message_deliveries, webhook_events | 4.7.4, 4.7.5 |
| Medya | media, media_variants, mediables | 5 |
| Site yapısı | menus, menu_items, settings, contact_channels | 6, 4.8 |
| Sürüm ve istatistik | revisions, content_stats_daily | 3, 8 |
| Altyapı | jobs, failed_jobs, cache, migrations | — |

- **TG-DB-07** event_registrations tablosunda (event_id, phone_e164) benzersiz indeksi mükerrer başvuruyu veritabanı düzeyinde engeller. Telefonlar E.164 biçiminde saklanır.

- **TG-DB-08** message_deliveries tablosunda (event_registration_id, template_type, attempt_group) benzersiz indeksi aynı mesajın iki kez gönderilmesini engeller.

- **TG-DB-09** audit_logs ve revisions yalnızca eklenir; uygulama bu tablolarda güncelleme ve silme yapmaz.

- **TG-DB-10** Silme işlemleri soft delete'tir. Çöp kutusundaki kayıtlar varsayılan 30 gün sonra zamanlanmış işle kalıcı silinir; süre ayarlardan değişir.

- **TG-DB-11** Günlük yedek saf PHP ile alınır (veritabanı dökümü + medya arşivi), app-data/backups/ altına yazılır, son 14 gün tutulur. Sunucu dışı kopya, Admin'in yedeği panelden kendi bilgisayarına indirmesiyle alınır; son indirmenin üzerinden 7 günden fazla geçtiyse panel uyarı gösterir. Geri yükleme ayda bir yerel ortamda denenir.

- **TG-DB-12** Başlangıç veri aktarımı tekrar çalıştırılabilir (idempotent) Artisan komutlarıyla yapılır ve sonunda kaynak ile hedef kayıt sayılarını tür bazında karşılaştıran bir rapor üretir.

## 6. Uygulama gereksinimleri

Her iş gereksinimi bölümü aşağıdaki teknik çözümle karşılanır; ayrıntılı davranış bölüm 9'daki senaryolarla doğrulanır.

| Kimlik | İş gereksinimi | Teknik çözüm |
|----|----|----|
| TG-APP-01 | 2 Roller | İki rol: Editör, Admin. Yetkiler Laravel Policy sınıflarında; her panel ekranı ve işlem policy kontrolünden geçer |
| TG-APP-02 | 3 Yayın durumları | Dört durumlu status + published_at; durum geçişleri tek bir durum makinesi sınıfında |
| TG-APP-03 | 3 Canlı önizleme | İmzalı, süreli önizleme adresi; açık/koyu tema ve mobil/masaüstü genişlik seçimi |
| TG-APP-04 | 3 Sürüm geçmişi | Her kayıtta revisions tablosuna tam anlık görüntü; geri alma yeni bir sürüm oluşturur |
| TG-APP-05 | 3 Dashboard | Filament widget'ları; sayılar 60 sn önbellekli |
| TG-APP-06 | 4.1 Günlük hikmet | Tarihe bağlı kayıtlar; atama yoksa günün sözü, tarihten türetilen tohumla söz havuzundan deterministik seçilir |
| TG-APP-07 | 4.2, 4.5 Yazım editörü | Blok tabanlı editör: başlık, paragraf, liste, Arapça blok (dir=rtl), kaynaklı alıntı, beyit, dipnot, imza. İçerik JSON blok olarak saklanır, HTML sunucuda üretilir |
| TG-APP-08 | 4.2 Otomatik alanlar | Slug Türkçe harf dönüşümüyle üretilir ve benzersizleştirilir; özet ve okuma süresi (dakikada 200 kelime) kayıt anında hesaplanır |
| TG-APP-09 | 4.2, 4.5 PDF'ten taslak | Saf PHP PDF metin çıkarıcı, kuyrukta çalışır; sonuç her zaman taslak durumundadır |
| TG-APP-10 | 4.3 Şiir editörü | Düz metin alanı; satır sonu mısra, boş satır kıta ayırıcı olarak ayrıştırılır |
| TG-APP-11 | 4.4 Mükerrer söz | Normalleştirilmiş metin üzerinde tam eşleşme ve benzerlik oranı eşiği (varsayılan %90) |
| TG-APP-12 | 4.5 İçindekiler | Bölüm başlıklarından sunucuda üretilen bağlantılı liste |
| TG-APP-13 | 4.6 Podcast sayfası | Spotify veya Apple bağlantısı olan seriler sorguyla listelenir; ayrı veri girilmez |
| TG-APP-14 | 4.7.1 Zoom gizliliği | Zoom bağlantısı ve şifresi hiçbir herkese açık yanıtta (HTML, JSON, RSS, site haritası) yer almaz; ayrı bir serileştirici sınıfı bu alanları dışlar |
| TG-APP-15 | 4.7.2 Başvuru formu | Sunucu taraflı doğrulama, libphonenumber ile numara kontrolü, bot doğrulama, honeypot, IP başına hız sınırı, onay metni sürümü ve zaman damgası kaydı |
| TG-APP-16 | 4.7.3 Başvuru yönetimi | Beş durumlu başvuru; kontenjan kontrolü veritabanı işlemi (transaction) içinde satır kilidiyle; toplu onay, aktarma, CSV/XLSX dışa aktarma |
| TG-APP-17 | 4.7.4 WhatsApp gönderimi | Her alıcı için ayrı kuyruk işi; Meta onaylı şablonlar; hız sınırına uyan geri çekilmeli yeniden deneme; zamanlanmış gönderim dakikalık cron ile |
| TG-APP-18 | 4.7.5 İletim takibi | Meta webhook'u imza doğrulamasıyla alınır, olaylar idempotent işlenir; durumlar: bekliyor, sırada, gönderildi, iletildi, okundu, hata |
| TG-APP-19 | 5 Medya | Sürükle-bırak yükleme; görseller Imagick ile yeniden boyutlandırılır, WebP varyantları üretilir, EXIF temizlenir |
| TG-APP-20 | 6 Menü ve ayarlar | Sıralanabilir menü öğeleri; ayarlar anahtar-değer tablosunda, önbellekli |
| TG-APP-21 | 7 Sesli Dinle | Ses dosyası ilişkisi varsa oynatıcı render edilir, yoksa işaretleme hiç üretilmez; ses dosyaları HTTP Range isteğini destekler |
| TG-APP-22 | 7 Arama | search_text üzerinde FULLTEXT; sözler sayfasında istemci taraflı anlık süzme |
| TG-APP-23 | 7 PWA | Service worker: kabuk önbellekte, içerik sayfaları “önce ağ, olmazsa önbellek”; panel ve form istekleri önbelleğe alınmaz. Kurulum daveti ve QR kodla açma korunur |
| TG-APP-24 | 8 Hız | Herkese açık sayfalar tam sayfa önbelleğinden sunulur; içerik yayınlandığında ilgili önbellek anında temizlenir |
| TG-APP-25 | 8 İstatistik | Çerezsiz sayaç; IP saklanmaz, günlük toplam tutulur |

Performans bütçesi (mobil, 4G profili): LCP 2,5 sn altı, önbellekli sayfada sunucu yanıtı 300 ms altı, Lighthouse performans ve erişilebilirlik puanı 90 ve üzeri. Bu değerler CI'da Lighthouse ile ölçülür.

## 7. Güvenlik gereksinimleri

Hedef seviye OWASP ASVS Seviye 2'dir; aşağıdaki sayısal eşikler varsayılandır ve ayarlardan değiştirilebilir.

**Kimlik doğrulama ve oturum**

- **TG-SEC-01** Parolalar Argon2id ile özetlenir. En az 12 karakter; bilinen sızıntı listelerindeki parolalar reddedilir.

- **TG-SEC-02** Hatalı giriş koruması hesap ve IP bazında kademelidir: 5 hatalı denemeden sonra 1 dk, sonraki her 5 denemede 5 dk, 15 dk, 60 dk bekleme. Bekleme süresince doğru parola da reddedilir. Hata mesajı hesabın var olup olmadığını belli etmez.

- **TG-SEC-03** Parola sıfırlama bağlantısı tek kullanımlıktır ve 60 dk geçerlidir. Sıfırlama sonrası tüm oturumlar kapatılır.

- **TG-SEC-04** 12 saat (720 dk) hareketsizlikte oturum kapanır. Girişte oturum kimliği yenilenir. Oturum çerezi Secure, HttpOnly, SameSite=Lax.

- **TG-SEC-05** Admin rolü için TOTP tabanlı iki adımlı doğrulama desteklenir.

- **TG-SEC-06** Giriş, çıkış, başarısız giriş, içerik ekleme, düzenleme, yayın durumu değişikliği, silme, kullanıcı ve yetki değişikliği audit_logs tablosuna kullanıcı, zaman ve hedef kayıtla yazılır.

**Girdi, çıktı ve istek güvenliği**

- **TG-SEC-07** Tüm durum değiştiren isteklerde CSRF belirteci zorunludur. Tek istisna imzası doğrulanan WhatsApp webhook'udur.

- **TG-SEC-08** Blade çıktısı varsayılan olarak kaçışlıdır. Zengin metin, izin listesiyle çalışan bir HTML temizleyiciden geçmeden kaydedilmez.

- **TG-SEC-09** Güvenlik başlıkları: nonce tabanlı Content-Security-Policy, Strict-Transport-Security (1 yıl), X-Content-Type-Options: nosniff, Referrer-Policy: strict-origin-when-cross-origin, frame-ancestors 'none'. HTTP istekleri HTTPS'e yönlendirilir.

- **TG-SEC-10** Hız sınırları: giriş, parola sıfırlama, katılım formu ve arama uç noktalarında IP başına dakikalık sınır.

**Dosya yükleme**

- **TG-SEC-11** İzinli türler: JPEG, PNG, WebP, AVIF, PDF, MP3, M4A. Tür, uzantıdan değil fileinfo ile dosya içeriğinden belirlenir. SVG yüklenemez.

- **TG-SEC-12** Yüklenen dosya rastgele adla saklanır; özgün ad yalnızca veritabanında tutulur. Yükleme yalnızca oturum açmış Editör ve Admin içindir.

**Kişisel veri (KVKK)**

- **TG-SEC-13** Katılımcı adı, telefonu ve e-postası yalnızca panelde, yetkili kullanıcıya gösterilir. Günlüklere telefon numarası maskelenerek yazılır.

- **TG-SEC-14** Açık rıza kaydı onay metninin sürümü ve zaman damgasıyla saklanır. Rızası olmayan numaraya mesaj gönderilemez.

- **TG-SEC-15** Admin, bir katılımcının tüm verisini dışa aktarabilir ve silebilir. Katılımcı verisi, kişinin başvurduğu son etkinlikten 12 ay sonra anonimleştirilir: ad, telefon ve e-posta silinir, sayısal özet kalır. Süre ayarlardan değişir. Aydınlatma metni panelden düzenlenen sabit bir sayfadır ve başvuru formundaki onay kutusundan bağlantı verilir.

**Dış servisler ve bağımlılıklar**

- **TG-SEC-16** WhatsApp webhook'u X-Hub-Signature-256 imzası doğrulanmadan işlenmez. Giden HTTP istekleri yalnızca izinli alan adlarına yapılır.

- **TG-SEC-17** Kritik veya yüksek seviyeli bilinen açık içeren bağımlılıkla PR merge edilemez. Güvenlik güncellemeleri 7 gün içinde uygulanır.

- **TG-SEC-18** Hata sayfaları yığın izi, dosya yolu veya sürüm bilgisi göstermez.

## 8. Git akışı ve dal koruması

Üretime giden tek yol, main dalına merge edilen bir PR'dır; her merge önce hazırlık ortamına çıkar, onayla üretime terfi eder. main, staging ve production dallarına kimse doğrudan yazamaz.

| Dal | Kim yazar | İçerik | Kim okur |
|----|----|----|----|
| feat/\*, fix/\*, chore/\*, docs/\* | Geliştirici | Çalışma dalları, kısa ömürlü | CI |
| main | Yalnızca PR merge'ü | Kaynak kod; vendor/ ve derleme çıktısı yok | Deploy iş akışı |
| staging | Yalnızca deploy iş akışı | Derlenmiş paket: kaynak + vendor/ + public/build/ + RELEASE | Hostinger hazırlık alt alan adı |
| production | Yalnızca deploy iş akışı, onaydan sonra | Hazırlıkta denenmiş paketin aynısı | Hostinger üretim |
| legacy | Geçiş süresince geliştirici | Mevcut sitenin bugünkü hali (bkz. bölüm 11) | Geçiş gününe kadar Hostinger üretim |

**main koruma kuralları**

- **TG-GIT-01** Değişiklik yalnızca PR ile girer. Kural yöneticiler dahil herkese uygulanır; bypass tanımlanmaz.

- **TG-GIT-02** Bölüm 10'da “zorunlu” işaretli tüm durum kontrolleri yeşil olmadan merge edilemez. Dal, merge öncesi main ile güncel olmalıdır.

- **TG-GIT-03** Zorunlu onay sayısı 0'tır, çünkü depoda tek geliştirici vardır ve kişi kendi PR'ını onaylayamaz. İkinci geliştirici katıldığında 1 onay ve CODEOWNERS incelemesi zorunlu yapılır.

- **TG-GIT-04** Yalnızca squash merge açıktır; geçmiş doğrusaldır. Force push ve dal silme yasaktır. Açık inceleme konuşması varken merge edilemez.

- **TG-GIT-05** PR başlığı Conventional Commits biçimindedir (feat:, fix:, chore: ...); squash commit mesajı bu başlık olur.

- **TG-GIT-06** PR şablonu şu alanları içerir: ne ve neden, karşılanan TG kimlikleri, eklenen testler, migration var mı, geri alma notu.

- **TG-GIT-07** Acil düzeltmeler de aynı yoldan geçer; kontrol atlanmaz.

**staging ve production koruma kuralları**

- **TG-GIT-08** Bu dallara yalnızca deploy iş akışının kimliği yazabilir; PR hedefi olamaz, force push ve silme yasaktır.

- **TG-GIT-09** Her deploy main'de vYYYY.AA.GG-N biçiminde etiketlenir ve otomatik sürüm notu üretilir.

**Depo ayarları**

- **TG-GIT-10** Koruma kuralları GitHub Ruleset olarak tanımlanır ve dışa aktarılmış JSON'ları .github/rulesets/ altında saklanır.

- **TG-GIT-11** Depoda secret scanning, push protection, Dependabot uyarıları ve güvenlik güncellemeleri açıktır.

- **TG-GIT-12** Yerelde pre-commit kancaları (Pint, ESLint, gitleaks) kurulur; kancalar CI'ın yerine geçmez, yalnızca geri bildirimi hızlandırır.

## 9. Test stratejisi

Testler dört seviyededir; iş davranışı, teknik olmayan bir okuyucunun da okuyabileceği Türkçe Gherkin senaryolarıyla tanımlanır ve Cypress ile tarayıcıda koşulur.

| Seviye | Araç | Neyi doğrular | Koşum |
|----|----|----|----|
| Unit | Pest (PHPUnit) | Tek sınıf veya fonksiyon; veritabanı ve ağ yok | Her PR, saniyeler |
| Komponent (sunucu) | Pest feature + Livewire/Filament test yardımcıları | Bir modülün HTTP, yetki, veritabanı ve kuyruk davranışı; gerçek MariaDB, sahte WhatsApp | Her PR |
| Komponent (arayüz senaryoları) | Cypress + Cucumber ön işlemcisi, Türkçe .feature dosyaları | Bir modülün tarayıcıdaki uçtan uca davranışı; Docker'daki uygulama, tohumlanmış veri, WhatsApp mock | Her PR |
| Duman | Cypress, @duman etiketli senaryolar | Canlı sitenin ayağa kalktığı; yalnızca okuma yapar | Her deploy sonrası |

Bunlara ek olarak mimari testler (Pest arch), erişilebilirlik (cypress-axe) ve performans (Lighthouse CI) kontrolleri koşulur.

### 9.1 Kurallar

- **TG-TST-01** Her TG-APP ve TG-SEC gereksinimi en az bir otomatik testle karşılanır; test dosyasında veya senaryo etiketinde gereksinim kimliği yer alır (@TG-APP-14).

- **TG-TST-02** Satır kapsamı genelde en az %80, app/Domain altında en az %90'dır. Eşiğin altında PR merge edilemez.

- **TG-TST-03** Senaryo dosyaları tests/senaryolar/\<modül\>/\*.feature altında, \# language: tr başlığıyla yazılır. Bir senaryo tek bir davranışı anlatır; adımlar arayüz ayrıntısı (buton kimliği, CSS sınıfı) içermez.

- **TG-TST-04** Cypress öğeleri yalnızca data-test özniteliğiyle seçer.

- **TG-TST-05** Her senaryo kendi verisini kurar ve diğerlerinden bağımsız koşabilir. Veri tohumlama ve saat ileri alma uç noktaları yalnızca APP_ENV=testing iken vardır; üretimde 404 döndüğü ayrı bir testle doğrulanır.

- **TG-TST-06** Testlerde gerçek WhatsApp, Zoom, SMTP veya bot doğrulama servisi çağrılmaz. Gerçek telefon numarası kullanılmaz.

- **TG-TST-07** Ziyaretçi senaryoları iki görünümde koşulur: mobil (390×844) ve masaüstü (1280×800). Tema senaryoları açık ve koyu temada tekrarlanır.

- **TG-TST-08** Mimari testler şunları zorlar: env() yalnızca config/ altında çağrılır; exec, shell_exec, system, passthru, proc_open, popen, symlink uygulama kodunda kullanılmaz; denetleyiciler doğrudan sorgu yazmaz.

- **TG-TST-09** Kararsız (flaky) test 2 iş günü içinde düzeltilir veya karantinaya alınır; yeniden deneme ile gizlenmez.

- **TG-TST-10** Hata düzeltmesi içeren her PR, hatayı yeniden üreten bir test ekler.

### 9.2 Örnek senaryolar

Giriş ve hatalı giriş koruması (tests/senaryolar/kimlik/giris.feature):

\# language: tr  
@TG-SEC-02  
Özellik: Yönetim paneline giriş ve hatalı giriş koruması  
  
Geçmiş:  
Diyelim ki "editor@ornek.test" e-postalı bir editör hesabı var  
  
Senaryo: Doğru bilgilerle giriş  
Eğer ki editör doğru parolasıyla giriş yaparsa  
O zaman özet kontrol ekranını görür  
  
Senaryo: Beş hatalı denemeden sonra bekleme süresi başlar  
Eğer ki editör 5 kez yanlış parola girerse  
O zaman "Çok fazla hatalı deneme. 1 dakika sonra tekrar deneyin." uyarısını görür  
Ve bekleme süresi dolmadan doğru parolayla da giriş yapamaz  
  
Senaryo: Bekleme süresi dolunca giriş açılır  
Diyelim ki editör 5 hatalı deneme nedeniyle beklemeye alınmış  
Eğer ki 1 dakika geçerse  
Ve editör doğru parolasıyla giriş yaparsa  
O zaman özet kontrol ekranını görür

Zoom katılım talebi (tests/senaryolar/etkinlik/katilim-talebi.feature):

\# language: tr  
Özellik: Zoom etkinliğine katılım talebi  
  
Geçmiş:  
Diyelim ki "Kelâm-ı Kadîm Dersi" adlı başvuruya açık bir Zoom etkinliği var  
  
@TG-APP-14  
Senaryo: Zoom bağlantısı ziyaretçiye gösterilmez  
Eğer ki ziyaretçi etkinlikler sayfasını açarsa  
O zaman etkinlik kartında "Katılım Talebi Oluştur" butonunu görür  
Ve sayfanın hiçbir yerinde Zoom bağlantısı veya toplantı şifresi yer almaz  
  
@TG-APP-15  
Senaryo: Geçerli başvuru alınır  
Eğer ki ziyaretçi adını ve geçerli bir cep telefonu numarasını girip onay kutusunu işaretleyerek formu gönderirse  
O zaman "Katılım talebiniz alınmıştır" mesajını görür  
Ve panelde bu etkinlik için "Onay Bekliyor" durumunda 1 başvuru listelenir  
  
@TG-DB-07  
Senaryo: Aynı numarayla ikinci başvuru yeni kayıt açmaz  
Diyelim ki test numarası "A" ile bu etkinliğe başvurulmuş  
Eğer ki aynı numarayla tekrar başvurulursa  
O zaman "Bu etkinlik için katılım talebiniz zaten alınmıştır" mesajı gösterilir  
Ve panelde bu numaraya ait yalnızca 1 başvuru bulunur  
  
Senaryo: Kontenjan dolunca form kapanır  
Diyelim ki etkinliğin kontenjanı 2 kişidir ve 2 onaylı katılımcısı vardır  
Eğer ki ziyaretçi etkinlik kartını açarsa  
O zaman başvuru formu yerine "Kontenjan dolmuştur" bilgisini görür  
  
Senaryo taslağı: Geçersiz telefon numarası reddedilir  
Eğer ki ziyaretçi telefon alanına "\<numara\>" yazıp formu gönderirse  
O zaman "Lütfen geçerli bir cep telefonu numarası girin" uyarısını görür  
  
Örnekler:  
\| numara \|  
\| 12345 \|  
\| +90 212 abc \|  
\| 0000000000 \|

WhatsApp gönderimi (tests/senaryolar/etkinlik/whatsapp-gonderim.feature):

\# language: tr  
@TG-APP-17 @TG-APP-18  
Özellik: Zoom bağlantısının WhatsApp ile bireysel gönderimi  
  
Senaryo: Sonradan onaylanan katılımcıya tekil gönderim  
Diyelim ki etkinliğin 3 onaylı katılımcısına Zoom bağlantısı gönderilmiş  
Ve editör 1 yeni başvuruyu onaylamış  
Eğer ki editör "Gönderilmeyenlere Gönder" işlemini başlatırsa  
O zaman yalnızca yeni katılımcıya 1 mesaj gönderilir  
Ve önceki 3 katılımcıya ikinci kez mesaj gitmez  
  
Senaryo: Mesaj her alıcıya kendi bilgileriyle gider  
Diyelim ki "Ayşe Yılmaz" adlı onaylı bir katılımcı var  
Eğer ki editör Zoom bağlantısını tüm onaylılara gönderirse  
O zaman Ayşe Yılmaz'a giden mesajda kendi adı, etkinlik adı, tarih, saat ve Zoom bağlantısı yer alır  
  
Senaryo: İletilemeyen mesaj hata nedeniyle görünür  
Diyelim ki WhatsApp bir katılımcı için "numara WhatsApp kullanmıyor" hatası döndürmüş  
Eğer ki editör katılımcı listesini "İletilemedi" durumuna göre filtrelerse  
O zaman bu katılımcıyı hata nedeniyle birlikte görür

Yayınlama ve okuyucu deneyimi (tests/senaryolar/icerik/makale.feature):

\# language: tr  
Özellik: Makale yayınlama ve okuma  
  
@TG-APP-02  
Senaryo: İleri tarihe zamanlanan makale saati gelince yayına girer  
Diyelim ki editör bir makaleyi yarın 09:00 için zamanlamış  
Ve ziyaretçi bugün makaleler listesinde bu makaleyi görmüyor  
Eğer ki saat yarın 09:00 olursa  
O zaman ziyaretçi makaleyi listede ve kendi sayfasında görür  
  
@TG-APP-21  
Senaryo: Ses dosyası olmayan makalede Sesli Dinle simgesi yoktur  
Diyelim ki ses dosyası yüklenmemiş yayında bir makale var  
Eğer ki ziyaretçi makaleyi açarsa  
O zaman "Sesli Dinle" simgesi görünmez  
  
@TG-APP-22  
Senaryo taslağı: Arama şapkalı harf ve büyük-küçük harf farkını gözetmez  
Diyelim ki başlığında "İrfân" geçen yayında bir makale var  
Eğer ki ziyaretçi "\<sorgu\>" kelimesini ararsa  
O zaman sonuçlarda bu makaleyi görür  
  
Örnekler:  
\| sorgu \|  
\| irfan \|  
\| İRFÂN \|  
\| irfân \|

### 9.3 Test kataloğu

Aşağıdaki liste asgari kapsamdır; her satırdaki başlık en az bir teste karşılık gelir.

| Modül | Unit testler | Komponent senaryoları |
|----|----|----|
| Kimlik ve oturum | Bekleme süresi hesaplayıcı; parola kuralı | Giriş; kademeli bekleme; parola sıfırlama; hareketsizlikte oturum kapanması; editörün admin ekranlarına erişememesi; denetim kaydında işlemin görünmesi |
| Yayın durumları | Durum makinesi geçişleri | Taslak ziyaretçiye görünmez; zamanlanmış yayın; arşive alma; önizleme; önceki sürüme dönme; çöp kutusundan geri yükleme |
| Günlük hikmet | Günün sözü seçici (aynı gün aynı söz, ardışık günlerde farklı söz); takvim çözümleyici | Atanmış âyet, hadis ve söz ana sayfada; atama yoksa havuzdan söz; takvimdeki planın günü gelince değişmesi; vitrin alanlarının düzenlenmesi |
| Makale ve deneme | Türkçe slug üretici; özet üretici; okuma süresi; blok→HTML dönüştürücü; dipnot numaralayıcı | Oluştur ve yayınla; Arapça bloğun sağdan sola görünmesi; PDF yüklenince “PDF olarak indir” butonu; PDF'ten taslak oluşturma; elle sıralama |
| Şiir | Mısra ve kıta ayrıştırıcı | Mısra sonları ve kıta boşlukları korunur; ses yüklenince Sesli Dinle görünür |
| Sözler | Metin normalleştirici; benzerlik ölçer; imzalı kopya metni | Mükerrer söz uyarısı; toplu içe aktarma; “Günün Sözü Olarak Ata”; anlık arama; rastgele söz; imzalı kopyalama |
| Külliyat | İçindekiler üretici; seri sıra numarası | Bölüm eklenince içindekiler güncellenir; kaynaklı alıntı kutusu; beyit bloğu; eseri olmayan seride “Yakında” etiketi; PDF'ten bölümlü taslak |
| Sohbet ve podcast | YouTube liste kimliği ayrıştırıcı | Liste varsa gömülü oynatıcı, yoksa bilgi kartı; podcast bağlantılı serinin Podcastler sayfasında otomatik listelenmesi |
| Etkinlik | Etkinlik durumu, son başvuru ve kontenjan kuralları | YouTube etkinliğinde doğrudan izleme bağlantısı; Zoom bilgisinin gizliliği; geçmiş etkinliğin listeden kalkması; etkinlik kopyalama; etkinlik yokken bilgilendirme metni |
| Katılım talebi | Telefon normalleştirici (E.164); form doğrulayıcı | Geçerli başvuru; mükerrer başvuru; geçersiz numara; onay kutusu işaretsiz; kontenjan dolu; son başvuru geçmiş; bot doğrulaması başarısız; devamlılık tercihi |
| Başvuru yönetimi | Müdavim sayacı; yedek liste kuralı | Tekli ve toplu onay; otomatik onay; engelli numaranın reddi; önceki haftadan aktarma; elle kayıt ekleme; arama ve filtre; CSV dışa aktarma |
| WhatsApp | Şablon doldurucu; mükerrerlik anahtarı; webhook imza doğrulayıcı; iletim durumu geçişleri | Tüm onaylılara gönderim; zamanlanmış gönderim; sonradan onaylanana tekil gönderim; yeniden gönder; hatalıları filtreleme; numarayı düzeltip yeniden gönderme; etkinlik özet raporu; rızasız numaraya gönderilmemesi |
| Medya | Dosya türü denetleyici; boyut hesaplayıcı | Sürükle-bırak yükleme; izinsiz türün reddi; büyük görselin küçültülmesi; türe göre filtre; medyanın ikinci içerikte tekrar kullanımı |
| Menü, ayarlar, sayfalar | Menü ağacı kurucu | Menü sırasının siteye yansıması; iletişim kanalı ekleme; alt bilgi metni; biyografi alanları; Tefekkürîlik sistem sayfası ve üst menü genişlik ölçümü; yeni sabit sayfa |
| Okuyucu deneyimi | Paylaşım bağlantısı üretici | Tema tercihinin hatırlanması; yazı boyutu; okuma ilerleme çubuğu; önceki/sonraki geçişi; site geneli arama; paylaşım menüsü; ses oynatıcıda duraklatma ve sarma; PWA manifest ve çevrimdışı okuma |
| Güvenlik ve altyapı | Mimari testler; HTML temizleyici | Gizli yolların 403/404 dönmesi; güvenlik başlıkları; CSRF'siz isteğin reddi; /health yanıtı; test uç noktalarının üretimde olmaması |

## 10. CI/CD iş akışları

Dört GitHub Actions iş akışı vardır: her PR'da kalite ve güvenlik kapıları, main'e merge sonrası hazırlık ortamına otomatik deploy, onayla üretime terfi ve gecelik derin kontroller.


teslim akışı · 9 adım, 1 geri dönüş

Kontrollerden biri kırmızıysa PR merge edilemez; bir sürüm ancak sağlık kontrolü ve duman testi geçince doğrulanmış sayılır.

### 10.1 ci.yml — her PR ve main'e her push

| İş | Ne yapar | Zorunlu |
|----|----|----|
| lint-php | Pint (biçim), PHPStan + Larastan seviye 8 (statik analiz), Rector kuru koşum | Evet |
| lint-ui | ESLint, Prettier, Stylelint, Blade biçim denetimi | Evet |
| lint-meta | composer validate, actionlint, gherkin-lint, PR başlığı Conventional Commits denetimi | Evet |
| test-unit | Pest unit ve mimari testler, kapsam eşiği | Evet |
| test-component | Pest feature testleri, MariaDB servis konteyneri; migration gidiş-dönüş denetimi | Evet |
| test-senaryo | Docker Compose ile uygulama + Cypress Cucumber senaryoları + cypress-axe; hata halinde video ve ekran görüntüsü artefaktı | Evet |
| build | composer install --no-dev, npm ci, vite build; üretim paketinin oluştuğunu doğrular | Evet |

### 10.2 security.yml — her PR, main'e her push ve haftalık

| İş | Ne yapar | Zorunlu |
|----|----|----|
| secrets | gitleaks ile tüm PR geçmişinde gizli bilgi taraması | Evet |
| deps | composer audit, npm audit, dependency-review; yüksek ve kritik açıkta başarısız | Evet |
| sast | Semgrep (PHP ve JavaScript kuralları) ve Psalm taint analizi; bulgular GitHub Security sekmesine SARIF olarak yüklenir | Evet |
| codeql | JavaScript ve iş akışı dosyaları için CodeQL (CodeQL PHP'yi kapsamaz; PHP tarafını sast işi karşılar) | Evet |
| config | Trivy ile Dockerfile, Compose ve .htaccess yapılandırma taraması | Evet |
| dast | OWASP ZAP temel taraması, CI'da ayağa kaldırılan uygulamaya karşı | Haftalık; PR'da isteğe bağlı |

### 10.3 deploy.yml — main'e her merge

1.  O commit için ci.yml ve security.yml sonuçlarının yeşil olduğunu doğrular.

2.  composer install --no-dev --optimize-autoloader ve npm ci && npm run build çalıştırır.

3.  Paketi hazırlar: kaynak + vendor/ + public/build/; tests/, docker/, .github/, node_modules/ çıkarılır. RELEASE dosyasına commit kimliği yazılır.

4.  Paketi staging dalına tek commit olarak yazar; Hostinger bunu hazırlık alt alan adının dizinine çeker.

5.  Sunucudaki dakikalık cron RELEASE değerinin değiştiğini görür: bakım modunu açar, migrate --force koşar, config, route ve view önbelleğini yeniler, tam sayfa önbelleğini temizler, bakım modunu kapatır. Hepsi aynı PHP süreci içinde çalışır; harici komut çağrılmaz.

6.  İş akışı hazırlık ortamının /health uç noktasını 5 dakikaya kadar yoklar. Commit kimliği eşleşince @duman senaryolarını hazırlık ortamına karşı koşar.

7.  Üretime terfi, production GitHub Environment'ındaki onay adımını bekler. Onaylanınca hazırlıkta denenen paketin aynısı, yeniden derlenmeden production dalına yazılır ve main etiketlenir.

8.  Hostinger paketi üretim dizinine çeker, cron 5. adımı üretimde uygular. İş akışı üretim /health uç noktasını yoklar ve yalnızca okuma yapan @duman senaryolarını canlı siteye karşı koşar.

9.  Herhangi bir adım başarısızsa iş akışı kırmızı olur, terfi durur ve e-posta bildirimi gider.

Geri alma: main'de bir revert PR'ı açılır ve normal yoldan merge edilir; acil durumda deploy.yml önceki etiketle elle çalıştırılır. Migration'lar geriye uyumlu olduğu için (TG-DB-02) kod geri alınırken şema geri alınmaz.

### 10.4 nightly.yml — her gece

Tüm Cypress senaryoları mobil ve masaüstü görünümde, Lighthouse CI (performans, erişilebilirlik, PWA bütçeleri), kırık bağlantı denetimi ve canlı sitede güvenlik başlığı denetimi koşulur.

### 10.5 Kurallar

- **TG-CI-01** Üçüncü taraf Action'lar tam commit SHA'ya sabitlenir; etiket (@v4) kullanılmaz.

- **TG-CI-02** Her iş akışı en az yetkili permissions bloğuyla başlar (contents: read); yazma yetkisi yalnızca deploy.yml içinde ve yalnızca gereken işte verilir.

- **TG-CI-03** deploy.yml, production ve staging adlı iki GitHub Environment kullanır; üretim ortamında onay adımı zorunludur; deploy anahtarları yalnızca bu ortamlarda tanımlıdır ve yalnızca main dalından erişilebilir.

- **TG-CI-04** Aynı anda tek deploy koşar (concurrency); sıradaki deploy iptal edilmez, bekler.

- **TG-CI-05** Fork'tan gelen PR'lar gizli bilgilere erişemez; pull_request_target kullanılmaz.

- **TG-CI-06** Dependabot haftalık olarak Composer, npm, GitHub Actions ve Docker bağımlılıkları için PR açar; bu PR'lar da tüm kapılardan geçer.

- **TG-CI-07** PR'da CI süresi hedefi 15 dakikanın altıdır; Composer, npm ve Cypress önbellekleri kullanılır, işler paralel koşar.

- **TG-CI-08** CI, yerelde aynı komutlarla çalıştırılabilir: make lint, make test, make senaryo.

<!-- -->

- **TG-CI-09** Depoda public/media/ altında izlenen bir dosya varsa lint-meta başarısız olur; böylece deploy, sunucudaki yüklenmiş dosyaların üzerine yazamaz.

## 11. Geçiş planı

Yeni yapı mevcut depoda kurulur; mevcut site geçiş gününe kadar legacy dalından yayında kalır ve geri dönüş tek bir Hostinger ayarıyla yapılır.

1.  **Mevcut siteyi sabitle.** Bugünkü main, legacy-son olarak etiketlenir ve bu noktadan legacy dalı açılır. hPanel'de üretim Git ayarı main yerine legacy dalına çevrilir. Canlı site değişmez; geçiş boyunca içerik düzeltmeleri legacy dalına yapılır.

2.  **main'i yeni yapıya aç.** Bölüm 8'deki koruma kuralları ve bölüm 10'daki iş akışları kurulur. İlk PR Laravel iskeletini getirir; mevcut CSS, yazı tipleri ve görseller resources/ altına taşınır.

3.  **Hazırlık ortamını kur.** Alt alan adı, ayrı veritabanı ve kullanıcısı, kendi .env dosyası ve dakikalık cron oluşturulur; hPanel'de bu dizin staging dalına bağlanır. Bu andan itibaren main'e her merge hazırlık ortamına çıkar.

4.  **Veri aktarımını hazırlıkta prova et.** Aktarım komutları (TG-DB-12) hazırlık veritabanında, kayıt sayıları eşitlenene ve biçim kontrolleri geçene kadar tekrar çalıştırılır.

5.  **Adresleri eşle.** Mevcut sitenin tüm adresleri listelenir; yeni yapıda aynı kalmayan her adres için 301 yönlendirmesi tanımlanır ve otomatik testle doğrulanır.

6.  **Geçişi hazırlıkta prova et.** Üretim geçişi adımları ve geri dönüş, bir kez hazırlık ortamında baştan sona denenir.

7.  **İçeriği dondur.** Geçişten 24 saat önce legacy dalına içerik değişikliği durur.

8.  **Geçiş günü.** Sırayla: public_html ve mevcut dosyaların tam yedeği indirilir; üretim veritabanı ve .env oluşturulur; public_html boşaltılır ve hPanel'de production dalına bağlanır; cron eklenir; veri aktarımı üretimde çalıştırılır; /health ve duman testleri koşulur.

9.  **Geri dönüş.** Duman testi geçmezse hPanel Git ayarı tekrar legacy dalına çevrilir; eski site dakikalar içinde geri gelir. Yeni veritabanı silinmez, sorun hazırlıkta giderilir.

10. **Kapanış.** Geçişten 30 gün sonra legacy dalı silinir; legacy-son etiketi kalır.

- **TG-MIG-01** Hostinger'da dal veya depo hedefi değiştirmek hedef dizindeki dosyaların üzerine yazabilir. Bu ayar her değiştirildiğinde önce yedek alınır; public/media/ dizini işlem öncesi ve sonrası dosya sayısıyla karşılaştırılır.

- **TG-MIG-02** Geçiş günü adımları depoda docs/gecis.md dosyasında kontrol listesi olarak tutulur ve prova sırasında güncellenir.

## 12. Kabul kriterleri ve açık konular

Proje, aşağıdaki koşulların tamamı sağlandığında canlıya alınmaya hazırdır.

- Bölüm 9.3'teki kataloğun tamamı otomatik testle karşılanmıştır ve main'de tüm zorunlu kontroller yeşildir.

- main ve production koruma kuralları etkindir; doğrudan push denemesi reddedilmektedir.

- Depo geçmişinde gizli bilgi yoktur; üretim .env dosyası public_html dışındadır ve TG-ENV-07 duman testi geçmektedir.

- Bölüm 3.2'deki PHP ayarları hPanel'de uygulanmıştır.

- Veri aktarım raporunda kaynak ve hedef kayıt sayıları tür bazında eşittir (TG-DB-12).

- Bir yedekten yerel ortama geri yükleme başarıyla denenmiştir.

- Performans bütçesi (bölüm 6) canlı sitede karşılanmaktadır.

- iPhone Safari ve Android Chrome'da uygulama kurulumu ve çevrimdışı okuma elle doğrulanmıştır.

**Netleşen konular** (22-11-2026)

| Konu | Karar |
|----|----|
| Cron aralığı ve türü | hPanel “Her dakika (\*)”, “Özel” komut türü; zamanlayıcı dakikada bir çalışır (TG-ENV-10) |
| Komut satırı PHP kısıtları | disable_functions listesi web ile aynı; TG-ARC-01 cron için de geçerli |
| Veritabanı | 11.8.9-MariaDB; Docker ve CI mariadb:11.8 kullanır |
| Medya dizini | Git deploy'u izlenmeyen dosyalara dokunmuyor; depoda aynı yolun bulunması CI ile engellenir (TG-CI-09) |
| WhatsApp onayları | Meta işletme doğrulaması ve şablon onayları Admin'in sorumluluğunda |
| Hazırlıkta WhatsApp | Yalnızca mock; hazırlık ortamı Meta'ya bağlanmaz (TG-CFG-10) |
| Yedek hedefi | Admin'in panelden kendi bilgisayarına indirdiği dosya (TG-DB-11) |
| Yükleme sınırı | En büyük dosya 50 MB; upload_max_filesize 64M |
| Hazırlık ortamı | staging.aykuttosun.org + ayrı veritabanı + staging dalı |
| Kişisel veri saklama | Son etkinlikten 12 ay sonra anonimleştirme (TG-SEC-15); hukuki inceleme yapılmayacak |
| Depo ve geçiş | Mevcut depo; geçiş bölüm 11'e göre |

**Açık konular**

- [ ] WhatsApp mesaj ücreti: Meta, şablon mesajlarını mesaj başına ücretlendirir ve bunun için ayrılmış bütçe yoktur. Üretimde gönderim açılmadan önce güncel ücret tarifesi Admin tarafından kontrol edilir; gönderim, ayarlardaki bir anahtarla kapalı başlar.

**Kaynaklar:** Aykut Tosun Web Sitesi ve Özel İçerik Yönetim Sistemi – İş Gereksinimleri Dokümanı V1.0 (20-11-2026); Hostinger PHP bilgi sayfası (PHP 8.5.13, 22-11-2026 tarihli çıktı).
