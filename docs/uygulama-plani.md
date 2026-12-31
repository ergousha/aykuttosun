# Uygulama Planı – aykuttosun.org Laravel + Filament

Kaynaklar: [`docs/gereksinimler/is-gereksinimleri.md`](gereksinimler/is-gereksinimleri.md) ve [`docs/gereksinimler/teknik-gereksinimler.md`](gereksinimler/teknik-gereksinimler.md) — *İş Gereksinimleri Dokümanı V1.0 (20-11-2026)* (bundan sonra **İG**) ve *Teknik Gereksinim Dokümanı (22-11-2026)* (bundan sonra **TG**). Bu plan TG'nin **nasıl ve hangi sırayla** uygulanacağını belirler ve paralel çalışan ajanlar (ve geliştiriciler) için **bağlayıcı sözleşmedir**. TG ile çelişen bir madde varsa TG geçerlidir; çelişki bu dosyada "Karar" olarak kayda geçirilir.

## 1. Sabitlenen sürümler

| Bileşen | Sürüm | Not |
|---|---|---|
| PHP | 8.5 (`php:8.5-apache`, sunucu 8.5.13) | Docker imajı sunucuyla aynı yama sürümü |
| MariaDB | `mariadb:11.8` (11.8.9) | `latest` yasak (TG-ENV-02) |
| Laravel | 13.x | |
| Filament | 5.x (Livewire 4) | Türkçe arayüz, yerleşik MFA (TOTP) |
| Pest | 5.x (+ arch, Livewire eklentileri) | |
| Larastan | 3.x, seviye 8 | |
| Node | 24 (Vite derlemesi ve Cypress) | |
| Yardımcı paketler | `smalot/pdfparser` (saf PHP PDF), `ezyang/htmlpurifier` (veya `mews/purifier`), `giggsey/libphonenumber-for-php`, `ifsnop/mysqldump-php` (saf PHP döküm), `intervention/image` (Imagick sürücüsü, GD yedek), `openspout/openspout` (XLSX) | `exec` gerektiren hiçbir paket kullanılmaz (TG-ARC-01) |

## 2. Depo düzeni

```
/                     Laravel kökü (public_html'e çekilen dizin)
├── .htaccess         her isteği public/ altına yönlendirir, gerisini reddeder (TG-ENV-07)
├── app/
│   ├── Domain/<Modül>/        saf iş mantığı (DB'siz unit test edilebilir; kapsam ≥ %90)
│   ├── Models/                Eloquent modeller
│   ├── Filament/Resources/<Modül>/   panel ekranları
│   ├── Http/Controllers/Site/ ziyaretçi denetleyicileri (sorgu yazmaz; sorgular model scope / Domain sorgu sınıflarında)
│   ├── Policies/              model başına policy (Laravel otomatik keşfi)
│   └── Support/               çapraz kesen altyapı (PageCache, Csp, Http allowlist …)
├── database/
│   ├── migrations/            modül başına ayrılmış zaman damgası blokları (§5)
│   ├── seeders/Modules/       modül başına seeder; DatabaseSeeder bu klasörü otomatik tarar
│   └── legacy/                eski sitenin data.js ve risaleler.js kopyaları (aktarım kaynağı)
├── resources/
│   ├── css/site.css           mevcut assets/style.css (birebir korunur)
│   ├── js/site.js             mevcut app.js davranışlarının Alpine + vanilla karşılığı
│   ├── views/site/<modül>/    ziyaretçi Blade şablonları
│   └── legacy-media/          eski sitedeki ikon ve logolar (aktarımla medya kütüphanesine alınır)
├── routes/
│   ├── web.php                yalnızca routes/site/*.php dosyalarını yükler
│   └── site/<modül>.php       her modül kendi rota dosyasına sahiptir
├── lang/tr/<modül>.php        modül başına çeviri dosyası
├── tests/
│   ├── Unit/<Modül>/  Feature/<Modül>/  Arch/
│   └── senaryolar/<modül>/*.feature   Türkçe Gherkin (Cypress)
├── docker/                    Dockerfile, php.ini, apache, whatsapp-mock
├── docs/                      bu plan, gecis.md, karar kayıtları
└── .github/                   iş akışları, rulesets/, PR şablonu, dependabot
```

Eski statik site `legacy` dalında ve `legacy-son` etiketinde yaşar. `main`'den statik HTML, `assets/`, `tools/` kaldırılır. **Tek istisna:** `.github/workflows/sync-tefekkurdenizi.yml` `main`'de kalır, çünkü zamanlanmış iş akışları varsayılan daldaki dosyadan çalışır ve bu iş `legacy` dalını checkout edip oraya yazar. Geçişten sonra kaldırılır (bkz. §9 açık konular).

## 3. Ortak sözleşmeler (tüm modüller uyar)

Bu sınıflar Dalga A'da yazılır; modüller yeniden yazmaz, kullanır. Ayrıntılı kurallar ve kullanım: `docs/kararlar.md` (K-A2-…).

| Sözleşme | Konum | Ne sağlar |
|---|---|---|
| `ContentStatus` enum | `app/Domain/Publishing` | `draft`, `scheduled`, `published`, `archived`; Türkçe etiketler |
| `PublicationStateMachine` | `app/Domain/Publishing` | izinli geçişler; `published_at` kuralları (TG-APP-02) |
| `HasPublication` trait | `app/Models/Concerns` | `status`, `published_at`, `scopeVisible()` = `status IN (published, scheduled) AND published_at <= now()` (zamanlanmış yayın cron'a bağlı değil, TG-DB-04) |
| `HasRevisions` trait | `app/Models/Concerns` | her kayıtta `revisions` tablosuna tam anlık görüntü; `restoreRevision()` yeni sürüm oluşturur (TG-APP-04) |
| `Auditable` trait + `AuditLogger` | `app/Models/Concerns`, `app/Domain/Audit` | ekleme/düzenleme/durum değişikliği/silme kayıtları; `audit_logs` yalnızca ekleme (TG-DB-09, TG-SEC-06) |
| `HasTurkishSlug` trait + `TurkishSlugger` | `app/Models/Concerns`, `app/Domain/Text` | Türkçe harf dönüşümlü, benzersizleştirilmiş slug (TG-APP-08) |
| `TurkishNormalizer` | `app/Domain/Text` | İ→i, I→ı küçültme, â→a, î→i, û→u sadeleştirme; aramada sorguya da uygulanır (TG-DB-06) |
| `HasSearchText` trait | `app/Models/Concerns` | `searchableText()` → `search_text` kolonu (FULLTEXT); `scopeSearch($q)` |
| `ReadingTime`, `ExcerptGenerator` | `app/Domain/Text` | 200 kelime/dk; özet boşsa metinden üretim |
| İçerik blokları | `app/Domain/Blocks`, `app/Filament/Forms/RichEditor` | Blok türleri: `heading`(h2/h3), `paragraph`, `list`, `arabic` (dir=rtl), `quote` (kaynaklı alıntı), `couplet` (beyit), `footnote`, `signature`. `BlockRenderer` JSON → güvenli HTML; `FootnoteNumberer`; `TableOfContents`; `BlockTipTapConverter` (JSON blok ↔ TipTap); tek akışkan Filament `RichEditor` (`ContentBlocks::make()`, modal açmadan satır içi düzenleme, `K-ED-05`) |
| `HtmlSanitizer` | `app/Domain/Security` | izin listesiyle zengin metin temizleyici (TG-SEC-08) |
| `Settings` | `app/Domain/Settings` + `settings` tablosu | anahtar-değer, önbellekli, hassas değerler şifreli; `settings('site.motto')` |
| `PageCache` + `CachePublicPage` | `app/Support/PageCache`, `app/Http/Middleware` | tam sayfa önbelleği ve `site` ara katman grubu (§4); `PageCache::bump()`, `PageCache::bumpAt()` |
| `CspNonce` | `app/Support/Csp` | istek başına nonce, `csp_nonce()`; önbellekte yer tutucu (§4.4, §4.6) |
| Güvenlik başlıkları ve CSP | `app/Http/Middleware/SecurityHeaders` (global), `config/security.php` `csp` | site ve panel politikaları; yeni kaynak (ör. bot doğrulama) yalnızca bu yapılandırmaya gerekçesiyle eklenir (K-B1-08/09) |
| Hız sınırları | `SecurityServiceProvider::RATE_LIMITS`, `App\Support\Http\NamedRateLimit` | `login`, `password-reset`, `katilim`, `arama` (IP/dk); rotada `StrictThrottle::class.':katilim'` (önce sayar, sonra denetler); sayaçlar `cache.limiter` = veritabanı deposunda (TG-SEC-10, K-B1-10, K-DD-01) |
| Dış HTTP izin listesi | `App\Support\Http\OutboundAllowlist`, `config/services.php` `outbound_allowlist` | `Http` facade'ının tüm istekleri (§4.10, K-B1-03) |
| Medya | `App\Models\Media`, `App\Models\Concerns\HasMedia`, `App\Filament\Forms\Components\MediaPicker`, `<x-media.picture>` (`App\View\Components\Media\Picture`), `App\Support\Media\MediaUploader`, `App\Domain\Media\MediaRole` | `mediables` çok biçimli ilişki, rol: `cover`, `audio`, `pdf`, `portrait`, `image`; `syncMedia()`, `firstMedia()`, `hasMediaFor()`; listelerde `->with('media.variants')`; programla yükleme `MediaUploader::upload()` (K-B2-07) |
| `PreviewUrl` + `VerifyPreviewSignature` | `app/Domain/Publishing`, `app/Http/Middleware` | imzalı, süreli önizleme adresi (TG-APP-03) |
| `NavigationGroup` enum | `app/Filament` | panel menü grupları (§6) |
| Site düzeni | `resources/views/site/layouts/app.blade.php`, `App\Support\Site\PageMeta`, `SiteShell`, `StructuredData` | ziyaretçi sayfalarının ortak kabuğu, baş etiketleri, JSON-LD; JS davranış kancaları (K-B3-01) |
| `PreviewAction` | `app/Filament/Actions` | panelde "Önizle": imzalı adres, tema ve genişlik seçimli çerçeve (TG-APP-03, K-B3-13) |
| `AdminOnlyPolicy` | `app/Policies` | yalnızca Admin'in yönettiği kayıtların policy tabanı (§4.9) |
| Roller | `roles` tablosu, `App\Domain\Access\RoleName`, `User::isAdmin()/isEditor()/canManageContent()` | panel erişimi: etkin ve rolü olan kullanıcı (§4.9) |
| `ContentPolicy` | `app/Policies` | içerik policy tabanı: Editör + Admin; kalıcı silme yalnızca Admin |
| `ContentColumns`, `TracksAuthors` | `app/Support/Database`, `app/Models/Concerns` | içerik tablosu ortak kolonları ve created_by/updated_by |
| Test uç noktaları | `routes/site/_testing.php`; denetleyiciler ve tohumlar `tests/Senaryo/` (autoload-dev), saat `App\Http\Middleware\ApplyTestingState` | yalnızca `APP_ENV=testing`: `POST /_test/seed/{senaryo}` (`Tests\Senaryo\Seeders\<Ad>Seeder`), `POST /_test/saat` (TG-TST-05, K-B4-06) |
| Senaryo `data-test` adları | `tests/senaryolar/README.md` "Anlaşılan data-test adları" | Cypress yalnızca `data-test` ile seçer (TG-TST-04); yeni adlar tabloya yazılır (K-BE-02) |
| Sürüm (`RELEASE`) ve deploy sonrası adımlar | `App\Support\Deployment\ReleaseState`, `PostDeploy`, `routes/console.php` `post-deploy` | deploy kökteki `RELEASE`'e commit SHA yazar; `/health` ve deploy sonrası adımlar aynı okuyucuyu kullanır; bakım sayfası `errors::503` (TG-ENV-06, TG-ENV-10, K-B4-03, K-B4-04) |
| `ContentType` enum + `ContentModels` | `app/Domain/Content`, `app/Support/Content` | içerik türü = morph takma adı (`Relation::morphMap`) = önizleme türü = dinleme sayacı türü; tür → model sınıfı (`::class`, K-C0-01, K-CE-01) |
| "Sesli Dinle", kart göstergesi, "PDF olarak indir" | `<x-site.sesli-dinle>`, `<x-site.sesli-dinle-simge>`, `<x-site.pdf-indir>` (`App\View\Components\Site`), `resources/js/moduller/sesli-dinle.js` | ses/PDF yoksa işaretleme yok; oynatıcı ilk oynatmada `GET /i/dinle/{tür}/{id}` (TG-APP-21, K-C0-02) |
| Dinleme sayacı | `content_stats_daily.listens` (`App\Support\Statistics\ContentStatsRecorder::recordListen`), `App\Support\Content\ListenCounter`, `routes/site/dinle.php` | gün (İstanbul) toplamı, atomik artırma, 204 + no-store, `throttle:dinle`; botlar ve önceden getirme sayılmaz (`HumanVisit`). Eski `listen_counts` tablosu Dalga E'de kaldırıldı (`2026_11_26_120000`, TG-APP-25, K-C0-03, K-D3-02, K-DD-04, K-EE-01) |
| Panel içerik kiti | `app/Filament/Content` | `PublicationFields`, `Pages\CreateContentRecord`/`EditContentRecord` (yayın hatası alanın altında), `ContentResource`, `ContentTable`, `RevisionHistoryAction` (TG-APP-01..04, K-C0-04) |
| Modül varlık yuvaları | `resources/css/moduller/<modül>.css`, `resources/js/moduller/<modül>.js` | her modül yalnızca kendi iki dosyasını düzenler (K-C0-05) |
| Örnek medya (tohumlar) | `Database\Seeders\Support\FixtureMedia` | `audio()`, `pdf()`, `image()`; idempotent, üretimde ve gerçek diskli testte yüklemez (K-C0-06) |
| PDF'ten taslak | `app/Domain/Pdf` (`PdfDrafter`, `PdfDraft`), `App\Jobs\CreateDraftFromPdf`, `App\Models\Contracts\DraftableFromPdf`, `App\Filament\Content\CreateDraftFromPdfAction` | PDF → bloklar; kuyrukta her zaman Taslak; panel bildirimi "Taslağı aç" (TG-APP-09, K-C0-08/09) |
| Ana sayfa kartları ve günlük hikmet | `App\Models\Contracts\ShowcaseContent`, `App\Support\DailyWisdom\{ShowcaseItems,ShowcaseCard,DailyWisdom}` | başka modülün kaydını ana sayfada kart olarak gösterme (Okuma Köşesi, İrfan Meclisleri, İrfan Risaleleri: başlık, özet, adres); bugünün âyeti/hadisi/sözü (K-C1-02, K-C1-06). Her içerik modeli `ShowcaseContent`'i uygular (K-CE-03) |
| Modül sorgu girişleri | `App\Support\Writings\WritingCatalog`, `Poem::forListing()`/`visible()`, `App\Domain\Kulliyat\KulliyatCatalog` (`shelves()`, `featuredBooks()`), `TalkSeries::visible()->withPodcast()->ordered()`, `Page::ofTemplate()`, `App\Support\Pages\PageRenderer::person()`, `App\Support\Sayings\SayingList` | başka modüllerin (D1–D4) içerik listelerini yeniden yazmadan kullanması; görünürlük her zaman modelin `visible` kapsamıyla (eserde serisi de yayında) |
| Site geneli arama | `App\Support\Search\SiteSearch`, `routes/site/arama.php` (`GET /arama`, `StrictThrottle:arama`) | bütün içerik türlerinde görünen kayıtlar, `scopeSearch` + `TurkishNormalizer`, tür başına sınırlı sonuç; D3 genişletir (TG-APP-22, K-CE-05) |
| Site haritası ve robots | `App\Support\Site\Sitemap`, `routes/site/sitemap.php` | `/sitemap.xml` (görünen içerik, PageCache sürümüyle önbellekli), `/robots.txt`; yeni modül ziyaretçi adreslerini `Sitemap::entries()`'e ekler (K-CE-08) |
| Menü rotaları | `SiteShellSeeder::ROUTE_ITEMS`, `convertModuleUrls()` | modül sayfalarının menü öğeleri `route` türündedir; yeni modül sayfası eski adresiyle buraya eklenir (K-CE-04) |
| Altın yazı rengi | `--gold-text` (`resources/css/site-extra.css`) | açık temada küçük altın yazı için AA karşıtlığı; modüller kendi karşıtlık düzeltmesini yazmaz (K-CE-07) |
| Modüller arası test kayıtları | `Tests\Support\Content\ContentFixtures::make(ContentType, …)` | her türden yayında gerçek kayıt (arama, harita, vitrin, eski adres testleri) |
| Etkinlik ve başvuru modeli | `App\Models\{Event,EventRegistration,Participant,BlockedNumber,ConsentText}`, `app/Domain/Events` | etkinlik (ContentType `etkinlik`), mecra kuralları (`EventMedium`), hesaplanan durum (`Event::availability()` → `EventAvailability`, `EventStatus`, `RegistrationClosure`), beş başvuru durumu ve geçişleri (`RegistrationStatus`, `RegistrationStateMachine`), (event_id, phone_e164) benzersizliği, telefonla tanınan katılımcı (TG-APP-14..16, TG-DB-07, K-D0-01..03) |
| Ziyaretçiye etkinlik | `App\Support\Events\EventPublicView` | etkinliğin ziyaretçiye çıkan TEK biçimi; Zoom bilgileri ve katılım notu yapısal olarak dışarıda; mimari test (TG-APP-14, K-D0-01) |
| Kontenjan ve onay | `App\Support\Events\CapacityGuard` (`approve`, `approveMany`) | onayın tek yolu: işlem + etkinlik satırı kilidi; yer yoksa Yedek Liste (TG-APP-16, K-D0-05) |
| Rıza ve mesaj kapısı | `App\Support\Events\{ConsentRecorder,MessagingGate}`, `consent_texts` | onay metni sürümü + zaman damgası; `canMessage()` = rıza var, geri alınmamış, engelsiz, anonim değil (TG-SEC-14, K-D0-04) |
| Telefon ve günlük maskeleme | `App\Domain\Events\{PhoneNumber,PhoneMasker}`, `App\Support\Logging\MaskPhoneNumbers` (config/logging.php tap) | E.164, cep denetimi, test numarası; günlükte numara maskeli (TG-APP-15, TG-SEC-13, K-D0-06) |
| Anonimleştirme | `App\Support\Events\ParticipantAnonymizer`, `Participant::dueForAnonymization()`, `App\Events\ParticipantAnonymized` | son etkinlikten N ay sonra (ayar) veya Admin isteğiyle kişisel veri silinir, sayısal özet kalır; olay diğer tabloları temizletir (TG-SEC-15, K-D0-03) |
| Etkinlik ziyaretçi sayfaları ve başvuru formu | `routes/site/etkinlik.php`, `App\Support\Events\{EventCatalog,EventPages,VisitorRegistrar}`, `App\Http\Requests\EventRegistrationRequest`, `App\Support\Http\Turnstile`, `App\Http\Middleware\AllowBotChallenge` | `/etkinlikler`, `/etkinlik/{slug}` (`site`, önbellekli); form `/etkinlik/{slug}/katilim` (`web`, CSRF, `StrictThrottle:katilim`, no-store); bot doğrulaması Turnstile (testte sahte), CSP eki yalnızca form sayfasında (TG-APP-14/15, K-D1-01..04) |
| Başvuru yönetimi (panel) | `App\Filament\Resources\{Events,EventRegistrations,Participants,BlockedNumbers,ConsentTexts}`, `App\Support\Events\{RegistrationTransfer,RegistrationExport,ParticipantDataExport,EventCopier}` | beş durum, CapacityGuard ile tekli/toplu onay, aktarma, elle kayıt, CSV/XLSX, kişinin verisini dışa aktarma/silme (Admin); D2 genişletmesi `App\Filament\Resources\Events\EventPanelExtensions` (işlem, kolon, süzgeç, ilişki yöneticisi ve `registrationQuery` yuvaları; WhatsApp'ı `App\Filament\WhatsApp\WhatsAppEventPanel` bağlar, K-DE-03) (TG-APP-16, TG-SEC-13/15, K-D1-05..10) |
| Etkinlik/WhatsApp ayar anahtarları | `App\Domain\Events\EventSettings`, `App\Domain\WhatsApp\WhatsAppSettings` | `events.*`, `participants.anonymize_after_months`, `whatsapp.*` (şifreli anahtarlar dahil); varsayılanlar `EtkinlikSeeder` (K-D0-07) |
| WhatsApp gönderimi | `App\Support\WhatsApp\{MessageDispatcher,ScheduledSends,DeliverySender,WhatsAppClient,WhatsAppConfig}`, `App\Jobs\SendWhatsAppMessage`, `app/Domain/WhatsApp` | şablonlar (`MessageTemplate`), gönderim emri (`MessageSend`), kişi başına deneme (`MessageDelivery`, (başvuru, tür, deneme grubu) benzersiz); alıcı başına kuyruk işi, rıza/engel kapısı, en çok bir kez, geri çekilme; ayar okuyucu panel → .env → ortam (TG-APP-17, TG-DB-08, K-D2-01..05) |
| WhatsApp webhook ve iletim takibi | `routes/site/whatsapp.php`, `App\Http\Middleware\VerifyWhatsAppSignature`, `App\Support\WhatsApp\{WebhookProcessor,EventMessaging}` | imza doğrulamalı, idempotent, sıra dışı bildirimde geri gitmeyen durumlar; etkinlik özeti ve başvuru sorgusuna son durum (TG-APP-18, TG-SEC-16, K-D2-06) |
| WhatsApp panel parçaları | `App\Filament\WhatsApp\{WhatsAppActions,WhatsAppColumns}`, `…\RelationManagers\MessageDeliveriesRelationManager`, `App\Filament\Pages\{EventMessagesPage,WhatsAppSettingsPage}` | D1'in etkinlik/başvuru ekranlarına eklenecek işlemler, kolonlar, süzgeç ve sekme (K-D2-09) |
| İçerik istatistiği | `content_stats_daily`, `App\Support\Statistics\{ContentStatsRecorder,ContentStatsReport,PageViewSubjects}`, `App\Http\Middleware\CountPageView` (site grubu, `CachePublicPage`'in önünde) | içerik + gün (İstanbul) başına okunma ve dinleme; önbellekten sunulan sayfa da sayılır; çerez/IP/kullanıcı aracısı saklanmaz, botlar sayılmaz; yeni `{slug}` içerik rotası `PageViewSubjects::SLUG_ROUTES`'a eklenir (TG-APP-25, K-D3-01/02) |
| Çöp kutusu | `App\Support\Trash\TrashBin`, Yönetim › Çöp Kutusu, `trash-purge` | bütün içerik türleri + medya; geri yükleme/kalıcı silme kaydın policy'siyle ve model üzerinden; `trash.retention_days` (TG-DB-10, K-D3-03) |
| Yedek | `App\Support\Backups\{BackupRunner,BackupStore,BackupRestorer,BackupScheduler}`, Yönetim › Yedekler, `backup`, `yedek:al`, `yedek:geri-yukle`, `bin/yedek-dene` | tek .tar (döküm + medya + manifest), dakikalık sürdürülebilir adımlar, 14 gün, imzalı indirme, 7 gün uyarısı (TG-DB-11, K-D3-04) |
| Operasyon ayarları ve özet | `App\Domain\Operations\OperationSettings` (`page_cache.enabled`, `trash.retention_days`), `App\Support\Operations\{DashboardData,ScheduledTaskRuns}`, `scheduled_task_runs` | önbellek anahtarı (TG-APP-24); Özet sayıları 60 sn önbellekli; adlandırılmış zamanlanmış işlerin son çalışması (TG-APP-05, K-D3-05/06) |
| Eski veri aktarımı | `App\Domain\Legacy` (`JsLiteral`, `LegacyDataset`, `LegacyType`, `FormatProfile(s)`, `LegacyMediaCatalog`), `App\Support\Legacy\LegacyImporter`, `legacy_imports` (`App\Models\LegacyImport`), `aktar:hepsi` / `aktar:rapor` / `aktar:medya-indir` | eski data.js/risaleler.js saf PHP ile okunur; tür başına idempotent aktarım, panelde düzenlenene `--force` olmadan dokunulmaz; kaynak/hedef + biçim raporu, başarısızsa çıkış kodu 1 (TG-DB-12, K-D4-01..06) |
| Eski adres eşlemesi | `App\Domain\Legacy\LegacyUrlMap`, `App\Support\Legacy\LegacyUrlChecker`, `aktar:adresler`, `database/legacy/eski-dosyalar.txt`, `docs/eski-adresler.md` | eski sitenin her dosyası: sayfa 301 → 200, sayfanın dosya yolu (`/x/index.html`) tek 301 ile `/x`'e (`site.eski-index`), `/logo/…` → `/brand/…`, kaldırılanlar 403/404 (plan §4.12, K-D4-07, K-DE-05, K-DD-06) |

İçerik tablolarının ortak kolonları (TG-DB-04): `id`, `slug` (unique), `status`, `published_at`, `sort_order`, `search_text` (+FULLTEXT), `created_by`, `updated_by`, zaman damgaları, `deleted_at`.

## 4. Mimari kararlar

1. **Zaman:** Uygulama ve veritabanı UTC. Gösterim `config('app.display_timezone') = Europe/Istanbul`; Filament tarih alanları ve Blade yardımcıları bu dilimle gösterir.
2. **Dizinler:** `bootstrap/app.php`, `dirname(base_path()).'/.env'` varsa `.env`'i oradan okur (`useEnvironmentPath`), `dirname(base_path()).'/app-data'` varsa storage ve önbellek dosyalarını oraya yazar (TG-CFG-02, TG-CFG-04). Yerelde ve CI'da depo içi varsayılanlar kullanılır.
3. **Medya:** `media` diski kökü `public/media`, adres `/media`. `storage:link` yok. Dosyalar Apache tarafından statik sunulur; böylece ses dosyalarında HTTP Range yerleşik çalışır (TG-APP-21). `public/media/.htaccess` PHP'yi kapatır (TG-ENV-08).
4. **Tam sayfa önbelleği:** Ziyaretçi GET yanıtları (oturumsuz, sorgu dizesi dışlanmış, 200) file önbelleğinde saklanır. Anahtar bir **sürüm numarası** içerir; herhangi bir yayın içeriği, menü veya ayar kaydedildiğinde sürüm artar → tüm site önbelleği anında geçersizleşir (TG-APP-24). İleri tarihe zamanlanan içerik kaydedilirken o an da önbelleğe işlenir (`PageCache::bumpAt`); an geçtikten sonraki ilk istekte sürüm artar, böylece zamanlanmış yayın cron olmadan önbellekli sayfalarda da görünür (TG-APP-02). Önbellek anahtarı sayfa üretilmeden önce alınır; üretim sırasında sürüm artarsa eski sayfa yeni sürüme yazılmaz. CSP nonce'u önbelleğe yer tutucu olarak yazılır ve her yanıtta taze nonce ile değiştirilir. Form içeren sayfalar (başvuru formu) önbelleğe alınmaz.
5. **Ziyaretçi oturumu:** Önbelleklenebilir ziyaretçi sayfaları oturum başlatmayan `site` ara katman grubunda çalışır (çerez yok). Form gönderen uç noktalar `web` grubundadır (CSRF zorunlu, TG-SEC-07).
6. **CSP:** Ziyaretçi sitesi nonce tabanlı katı CSP. Panel (Filament/Livewire/Alpine) için gereken gevşetmeler yalnızca `/panel` altında ve gerekçesiyle `docs/kararlar.md`'ye yazılır. Önizleme rotası panel içinden iframe'de açılabilmesi için `frame-ancestors 'self'` kullanır; diğer her yerde `'none'`.
7. **İstatistik (TG-APP-25):** Sayfa görüntüleme sunucu tarafında, önbellekten sunulan yanıtlarda da sayılır (içerik türü + kimlik + gün toplamı). Sesli dinleme, oynatıcının bir kez gönderdiği, durum değiştirmeyen sayaç isteğiyle (`GET /i/dinle/{tür}/{id}`, hız sınırlı, 204) sayılır; IP ve çerez saklanmaz. Bu istek yalnızca bir sayaç artırdığı için CSRF istisnası değildir (GET).
8. **Panel adresi:** `/panel`. Giriş Filament giriş sayfası; hatalı giriş koruması özel `LoginThrottle` ile `login_attempts` tablosunda hesap + IP bazında (TG-SEC-02).
9. **Roller:** `roles` tablosu (`editor`, `admin`) + `users.role_id`. Yetkiler policy sınıflarında; Admin her şeyi yapar, Editör kullanıcı/ayar/menü/yedek/iletişim kanalı/logolar dışında her şeyi.
10. **Dış HTTP:** Tüm giden istekler `Http` istemcisinin `allowlist` ara katmanından geçer; izinli alan adları `config/services.php` `outbound_allowlist` (TG-SEC-16). `allow_url_fopen` kullanılmaz.
11. **Kuyruk ve zamanlayıcı:** `database` kuyruğu. `routes/console.php` içinde `Schedule::call/job` ile: kuyruk işleme (`queue:work --stop-when-empty --max-time=50` eşdeğeri in-process), deploy sonrası adımlar (RELEASE değişimi), çöp kutusu temizliği, yedek, anonimleştirme, zamanlanmış WhatsApp gönderimi. Harici süreç yok (TG-ARC-01/02).
12. **Adresler:** Eski adres yapısı korunur (`/makale/{slug}`, `/deneme/{slug}`, `/siir/{slug}`, `/risale/{slug}`, `/sohbet/{slug}`, `/makaleler`, `/denemeler`, `/siirler`, `/sozler`, `/kitaplar`, `/sohbetler`, `/podcastler`, `/etkinlikler`, `/iletisim`, `/aykut-tosun`, `/uygulama`, `/yazilar`). Sondaki eğik çizgili eski adresler 301 ile eğik çizgisize gider; eski `/#/…` bağlantıları istemci tarafında yönlendirilir. Tüm eski adresler otomatik testle doğrulanır (`tests/Feature/Integration/LegacyUrlsTest.php`: `legacy` dalındaki her `index.html`, K-CE-09).

## 5. Migration zaman damgası blokları

Paralel çalışan dalların çakışmaması için her modül yalnızca kendi bloğunda migration üretir:

| Blok | Modül |
|---|---|
| `2026_11_23_000000`–`000999` | Laravel iskeleti + çekirdek (users, roles, sessions, jobs, cache, settings, revisions, audit_logs) |
| `2026_11_23_001000`–`001999` | Kimlik ve güvenlik (login_attempts, MFA alanları) |
| `2026_11_23_002000`–`002999` | Medya |
| `2026_11_23_003000`–`003999` | Site kabuğu (menus, menu_items, contact_channels) |
| `2026_11_24_010000`… | Günlük hikmet |
| `2026_11_24_020000`… | Makale ve deneme |
| `2026_11_24_030000`… | Şiir |
| `2026_11_24_040000`… | Sözler |
| `2026_11_24_050000`… | Külliyat |
| `2026_11_24_060000`… | Sohbet ve podcast |
| `2026_11_24_070000`… | Sabit sayfalar, biyografi |
| `2026_11_25_080000`–`080099` | Etkinlik ve başvuru temeli (D0: events, participants, consent_texts, event_registrations, blocked_numbers) |
| `2026_11_25_080100`–`080999` | Etkinlik ve başvuru ekleri (D1; kullanılmadı, migration gerekmedi) |
| `2026_11_25_090000`… | WhatsApp mesajlaşma (D2: message_templates, message_sends, message_deliveries, webhook_events) |
| `2026_11_25_100000`… | İstatistik, yedek, arama, çöp kutusu (D3: content_stats_daily, scheduled_task_runs) |
| `2026_11_25_110000`… | Veri aktarımı (D4: legacy_imports) |
| `2026_11_26_120000`… | Sağlamlaştırma (Dalga E: eski `listen_counts` tablosunun kaldırılması) |

## 6. Panel menüsü (Türkçe)

`Özet` (dashboard) · `Günlük Hikmet` (Âyetler, Hadisler, Günün Sözü takvimi, Ana Sayfa Vitrini) · `Yazılar` (Makaleler, Denemeler, Şiirler, Sözler) · `Külliyat` (Seriler, Eserler) · `Sohbetler` (Seriler) · `Etkinlikler` (Etkinlikler, Başvurular, Katılımcılar, Engellenenler, Mesaj Şablonları, WhatsApp Gönderimi, Onay Metinleri, Etkinlik Ayarları) · `Medya` · `Site` (Sayfalar, Menüler, İletişim Kanalları, Ayarlar, WhatsApp Ayarları) · `Yönetim` (Kullanıcılar, Denetim Kaydı, Yedekler, Çöp Kutusu, İstatistikler).

## 7. Dalgalar ve ajan orkestrasyonu

Her dalga bir Workflow çalıştırmasıdır. Paralel ajanlar **ayrı git worktree'lerinde** ve ayrı dallarda çalışır; her biri kendi test veritabanını kullanır (`bin/test`, §8). Dalga sonunda bir **entegrasyon ajanı** dalları sırayla `feat/yeni-yapi` dalına birleştirir, her birleştirmeden sonra tüm test takımını koşar. Ardından **bağımsız doğrulayıcılar** dalganın TG kimliklerini tek tek karşı-kanıt arayarak denetler; bulgular düzeltme turuna girer. Bir dalga yeşil olmadan sonraki başlamaz.

| Dalga | İş paketleri (paralel) | Kapsanan TG kimlikleri |
|---|---|---|
| **A – Temel** (sıralı) | A1 iskelet, Docker, araçlar, Makefile, dizin düzeni, CI'ın yerel karşılıkları · A2 çekirdek sözleşmeler (§3) | ARC-01..03, ENV-01..08, CFG-01..05, DB-01..05/09/10, TST-08 |
| **B – Altyapı** | B1 kimlik ve güvenlik (roller, giriş koruması, parola, oturum, MFA, başlıklar, CSP, hız sınırları, /health, hata sayfaları, kullanıcı ve denetim ekranları) · B2 medya kütüphanesi · B3 site kabuğu (Blade düzeni, mevcut CSS, tema, okuma araçları, paylaşım, PWA, menüler, iletişim kanalları, ayarlar) · B4 CI/CD (ci, security, deploy, nightly, rulesets, Dependabot, PR şablonu, pre-commit, Cypress + Türkçe Cucumber altyapısı, deploy sonrası cron adımları) | SEC-01..12/18, APP-01/03/05(iskelet)/19/20/23, ENV-06/07, GIT-*, CI-*, TST-03..07 |
| **C – İçerik** | C1 günlük hikmet + vitrin · C2 makale ve deneme (blok editör, PDF'ten taslak, PDF indir, sesli dinle) · C3 şiir · C4 sözler · C5 külliyat · C6 sohbet ve podcast · C7 biyografi, iletişim sayfası, uygulama rehberi, sabit sayfalar | APP-02/04/06..13/21/22, DB-06 |
| **D – Etkinlik ve operasyon** | D1 etkinlik + başvuru formu + başvuru yönetimi · D2 WhatsApp (şablonlar, gönderim, webhook, mock) · D3 arama, istatistik, tam sayfa önbelleği ayarı, yedek, çöp kutusu, dashboard (zamanlanmış anonimleştirme D1'e alındı, K-D1-09) · D4 veri aktarımı (TG-DB-12) + adres eşleme | APP-14..18/24/25, SEC-13..17, DB-07/08/11/12 |
| **E – Sağlamlaştırma** | gereksinim kapsam denetimi (her TG-APP/TG-SEC için test, TST-01), güvenlik incelemesi, Lighthouse/erişilebilirlik, docs/gecis.md provası | TST-01/02, kabul kriterleri |

## 8. Yerel çalışma ve ajan kuralları

- Yerelde PHP yoktur; **her PHP/Composer/Node komutu Docker'da** çalışır: `bin/php`, `bin/composer`, `bin/npm`, `bin/test`, `make lint|test|senaryo`.
- `bin/test`, çalıştığı dizinden türetilen ayrı bir veritabanında (`test_<dizin>`) ortak `db` konteynerine karşı koşar; böylece paralel worktree'ler birbirini bozmaz. Argümansız çağrıda CI gibi beş süreç koşar (Unit, Arch, FeatureA, FeatureB, FeatureC); Unit ve Feature parçaları üretimdeki 256M sınırıyla, yalnızca kaynak ayrıştıran Arch 1G ile (K-CE-02, K-D0-09, K-DE-01, K-DE-02, K-ED-28).
- Yeni worktree'de ilk komut `bin/worktree-setup`: ana checkout'taki `vendor/` ve `node_modules/` klasörlerini APFS klonuyla kopyalar (sembolik bağ kullanılmaz; Composer autoload yolları bozulur).
- Ajan yalnızca kendi modülünün dosyalarına ve kendi migration bloğuna yazar. Ortak dosyaya (ör. `composer.json`, `NavigationGroup`, `config/*`) dokunmak gerekirse değişikliği en küçük tutar ve raporunda belirtir.
- Her TG kimliği en az bir testte geçer: Pest testinde `->group('TG-APP-14')` veya açıklamada kimlik; senaryolarda `@TG-APP-14` etiketi (TST-01).
- Commit mesajları Conventional Commits; `Co-Authored-By` satırı eklenmez.
- Gerçek WhatsApp, Zoom, SMTP, Turnstile çağrılmaz; gerçek telefon numarası kullanılmaz (TST-06). Test numaraları `+90 555 000 00 0X` aralığından.

## 9. Açık konular ve kullanıcı kararı gerekenler

- **GitHub tarafı:** Rulesets, Environments (`staging`, `production`), deploy anahtarı, secret scanning ayarları depoda JSON/doküman olarak hazırlanır; uygulanması depo sahibinin onayıyla yapılır.
- **Hostinger tarafı:** staging alt alan adı, veritabanları, hPanel PHP ayarları (TG §3.2) ve cron elle yapılır; adımlar `docs/gecis.md`'de.
- **tefekkurdenizi.com eşitlemesi:** Geçişten sonra günlük âyet/hadis/söz yeni panelden girilecek. Otomatik eşitlemenin yeni yapıda bir Artisan komutu olarak sürmesi isteniyorsa ayrıca karar verilmeli; bu planda yalnızca ilk aktarım (TG-DB-12) var.
- **WhatsApp ücreti:** Gönderim, ayarlardaki `whatsapp.enabled` anahtarıyla kapalı başlar (TG §12).
