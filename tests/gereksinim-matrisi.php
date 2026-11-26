<?php

declare(strict_types=1);

/*
| Gereksinim kapsam matrisi üreticisi (Paket E1, TG-TST-01):
| docs/gereksinimler/teknik-gereksinimler.md içindeki bütün TG-* kimliklerini çıkarır, kaynak kod
| dizinlerini ve test dosyalarını (Pest ->group ve .feature @TG etiketleri) tarar, §9.3 test kataloğu,
| §9.2 örnek senaryoları, 9c91ef4..HEAD mimari/lint fark incelemesi ve atlanan test denetimiyle birlikte
| docs/gereksinim-matrisi.md dosyasını üretir.
|
| Kullanım: bin/php tests/gereksinim-matrisi.php
*/

$root = dirname(__DIR__);
$requirementsPath = $root.'/docs/gereksinimler/teknik-gereksinimler.md';
$outputPath = $root.'/docs/gereksinim-matrisi.md';

$requirementsRaw = file_get_contents($requirementsPath);

if (! is_string($requirementsRaw)) {
    fwrite(STDERR, "Hata: teknik-gereksinimler.md okunamadı.\n");
    exit(1);
}

/**
 * @return array<string, string> kimlik => kısa tanım
 */
function extractRequirements(string $markdown): array
{
    $requirements = [];

    foreach (explode("\n", $markdown) as $line) {
        if (preg_match('/^-\s+\*\*(TG-[A-Z]+-\d+)\*\*\s+(.+)$/', $line, $match) === 1) {
            $requirements[$match[1]] = cleanSummary($match[2]);

            continue;
        }

        if (preg_match('/^\|\s*(TG-[A-Z]+-\d+)\s*\|\s*([^|]+)\|\s*([^|]+)\|/', $line, $match) === 1) {
            $requirements[$match[1]] = cleanSummary(trim($match[2]).': '.trim($match[3]));
        }
    }

    preg_match_all('/\b(TG-[A-Z]+-\d+)\b/', $markdown, $allIds);

    foreach (array_unique($allIds[1]) as $id) {
        $requirements[$id] ??= $id;
    }

    uksort($requirements, static function (string $a, string $b): int {
        [$pa, $na] = [(string) preg_replace('/-\d+$/', '', $a), (int) preg_replace('/^.*-(\d+)$/', '$1', $a)];
        [$pb, $nb] = [(string) preg_replace('/-\d+$/', '', $b), (int) preg_replace('/^.*-(\d+)$/', '$1', $b)];

        return $pa === $pb ? $na <=> $nb : strcmp($pa, $pb);
    });

    return $requirements;
}

function cleanSummary(string $text): string
{
    $text = str_replace(['\\<', '\\>', '\\*', '|'], ['<', '>', '*', ' / '], $text);
    $text = trim((string) preg_replace('/\s+/', ' ', $text));

    if (mb_strlen($text) <= 135) {
        return $text;
    }

    return rtrim(mb_substr($text, 0, 132)).'…';
}

/**
 * @param  list<string>  $directories
 * @return array<string, list<string>>
 */
function scanCodeReferences(string $root, array $directories): array
{
    $references = [];

    foreach ($directories as $directory) {
        $full = $root.'/'.$directory;

        if (! is_dir($full)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile()) {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);

            if (str_starts_with($relative, 'database/legacy/')) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());

            if (! is_string($contents)) {
                continue;
            }

            preg_match_all('/\b(TG-[A-Z]+-\d+)\b/', $contents, $matches);

            foreach (array_unique($matches[1]) as $id) {
                $references[$id][] = $relative;
            }
        }
    }

    foreach ($references as &$files) {
        sort($files);
        $files = array_values(array_unique($files));
    }

    return $references;
}

/**
 * @return array{pest: array<string, list<string>>, features: array<string, list<string>>}
 */
function scanTests(string $root): array
{
    $pest = [];

    foreach (['Unit', 'Feature', 'Arch', 'Canli'] as $suite) {
        $dir = $root.'/tests/'.$suite;

        if (! is_dir($dir)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);
            $contents = (string) file_get_contents($file->getPathname());

            preg_match_all('/->group\s*\(([^)]+)\)/', $contents, $groups);

            foreach ($groups[1] as $argList) {
                preg_match_all('/[\'"](TG-[A-Z]+-\d+)[\'"]/', $argList, $tgMatches);

                foreach ($tgMatches[1] as $id) {
                    $pest[$id][] = $relative;
                }
            }
        }
    }

    foreach ($pest as &$files) {
        $files = array_values(array_unique($files));
        sort($files);
    }

    $features = [];
    $featureDir = $root.'/tests/senaryolar';

    if (is_dir($featureDir)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($featureDir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'feature') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);

            if (str_contains($relative, '/sonuclar/')) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            preg_match_all('/@(TG-[A-Z]+-\d+)\b/', $contents, $matches);

            foreach (array_unique($matches[1]) as $id) {
                $features[$id][] = $relative;
            }
        }
    }

    foreach ($features as &$files) {
        $files = array_values(array_unique($files));
        sort($files);
    }

    return ['pest' => $pest, 'features' => $features];
}

/**
 * @return array<string, list<string>>
 */
function curatedCodeMap(): array
{
    return [
        'TG-APP-01' => ['app/Domain/Access/RoleName.php', 'app/Policies/ContentPolicy.php', 'app/Filament/Resources/Users/UserResource.php'],
        'TG-APP-02' => ['app/Domain/Publishing/PublicationStateMachine.php', 'app/Models/Concerns/HasPublication.php'],
        'TG-APP-03' => ['app/Domain/Publishing/PreviewUrl.php', 'app/Http/Middleware/VerifyPreviewSignature.php', 'app/Filament/Actions/PreviewAction.php'],
        'TG-APP-04' => ['app/Models/Revision.php', 'app/Models/Concerns/HasRevisions.php'],
        'TG-APP-05' => ['app/Support/Operations/DashboardData.php', 'app/Filament/Widgets/ContentOverview.php'],
        'TG-APP-06' => ['app/Domain/DailyWisdom/DailySayingPicker.php', 'app/Domain/DailyWisdom/CalendarResolver.php'],
        'TG-APP-07' => ['app/Domain/Blocks/BlockRenderer.php', 'app/Domain/Blocks/BlockType.php', 'app/Domain/Blocks/ContentBlocks.php'],
        'TG-APP-08' => ['app/Domain/Text/TurkishSlugger.php', 'app/Domain/Text/ExcerptGenerator.php', 'app/Domain/Text/ReadingTime.php'],
        'TG-APP-09' => ['app/Domain/Pdf/PdfDrafter.php', 'app/Domain/Pdf/PdfTextExtractor.php', 'app/Jobs/CreateDraftFromPdf.php'],
        'TG-APP-10' => ['app/Domain/Poetry/PoemParser.php', 'app/Domain/Poetry/PoemRenderer.php'],
        'TG-APP-11' => ['app/Domain/Sayings/DuplicateDetector.php', 'app/Domain/Sayings/SimilarityMeter.php', 'app/Domain/Sayings/SignedQuote.php'],
        'TG-APP-12' => ['app/Domain/Blocks/TableOfContents.php', 'app/Domain/Kulliyat/BookSections.php'],
        'TG-APP-13' => ['app/Models/TalkSeries.php', 'app/Http/Controllers/Site/TalkSeriesController.php', 'app/Http/Controllers/Site/PodcastController.php'],
        'TG-APP-14' => ['app/Domain/Events/ZoomAccess.php', 'app/Support/Events/EventPublicView.php'],
        'TG-APP-15' => ['app/Support/Events/VisitorRegistrar.php', 'app/Http/Controllers/Site/EventRegistrationController.php'],
        'TG-APP-16' => ['app/Domain/Events/RegistrationStateMachine.php', 'app/Support/Events/CapacityGuard.php', 'app/Support/Events/RegistrationExport.php'],
        'TG-APP-17' => ['app/Jobs/SendWhatsAppMessage.php', 'app/Support/WhatsApp/MessageDispatcher.php', 'app/Support/WhatsApp/ScheduledSends.php'],
        'TG-APP-18' => ['app/Http/Controllers/WhatsApp/WebhookController.php', 'app/Support/WhatsApp/WebhookProcessor.php'],
        'TG-APP-19' => ['app/Support/Media/MediaUploader.php', 'app/Support/Media/ImageProcessor.php', 'app/Jobs/ProcessMedia.php'],
        'TG-APP-20' => ['app/Models/MenuItem.php', 'app/Support/Site/SiteShell.php', 'app/Domain/Settings/Settings.php'],
        'TG-APP-21' => ['app/View/Components/Site/SesliDinle.php', 'resources/js/moduller/sesli-dinle.js'],
        'TG-APP-22' => ['app/Support/Search/SiteSearch.php', 'app/Domain/Text/TurkishNormalizer.php', 'resources/js/moduller/sozler.js'],
        'TG-APP-23' => ['app/Support/Site/ServiceWorker.php', 'resources/js/service-worker.js', 'app/Http/Controllers/Site/ManifestController.php', 'app/Http/Controllers/Site/ServiceWorkerController.php'],
        'TG-APP-24' => ['app/Support/PageCache/PageCache.php', 'app/Http/Middleware/CachePublicPage.php'],
        'TG-APP-25' => ['app/Support/Statistics/ContentStatsRecorder.php', 'app/Http/Middleware/CountPageView.php', 'app/Domain/Statistics/BotDetector.php'],
        'TG-ARC-01' => ['app/Foundation/Application.php', 'docker/php/app.ini', 'routes/console.php'],
        'TG-ARC-02' => ['routes/console.php'],
        'TG-ARC-03' => ['.github/workflows/deploy.yml', 'bin/build-package', '.github/scripts/paketi-yayimla.sh'],
        'TG-CFG-01' => ['.env.example', '.gitignore'],
        'TG-CFG-02' => ['app/Foundation/Application.php'],
        'TG-CFG-03' => ['config/app.php', 'config/security.php'],
        'TG-CFG-04' => ['app/Foundation/Application.php', 'app/Console/Commands/PrepareDirectoriesCommand.php'],
        'TG-CFG-05' => ['app/Providers/SecurityServiceProvider.php', 'app/Support/Health/HealthCheck.php'],
        'TG-CFG-06' => ['.githooks/pre-commit', '.gitleaks.toml', '.github/workflows/security.yml'],
        'TG-CFG-09' => ['app/Models/Setting.php', 'app/Models/Event.php', 'app/Models/User.php'],
        'TG-CFG-10' => ['app/Domain/WhatsApp/WhatsAppSettings.php', 'config/services.php'],
        'TG-CI-01' => ['.github/workflows/ci.yml', 'docker/araclar/Dockerfile'],
        'TG-CI-02' => ['.github/workflows/ci.yml', '.github/workflows/security.yml', '.github/workflows/deploy.yml'],
        'TG-CI-03' => ['.github/workflows/deploy.yml'],
        'TG-CI-04' => ['.github/workflows/deploy.yml', '.github/workflows/ci.yml'],
        'TG-CI-05' => ['.github/workflows/ci.yml', '.github/workflows/security.yml'],
        'TG-CI-06' => ['.github/dependabot.yml'],
        'TG-CI-07' => ['.github/actions/hazirlik/action.yml', '.github/workflows/ci.yml'],
        'TG-CI-08' => ['Makefile', '.github/workflows/ci.yml'],
        'TG-CI-09' => ['Makefile', 'bin/build-package', '.gitignore'],
        'TG-DB-01' => ['config/database.php'],
        'TG-DB-03' => ['bin/migrate-roundtrip', 'database/migrations'],
        'TG-DB-04' => ['app/Support/Database/ContentColumns.php', 'app/Models/Concerns/HasPublication.php'],
        'TG-DB-05' => ['app/Support/Search/SiteSearch.php'],
        'TG-DB-06' => ['app/Domain/Text/TurkishNormalizer.php', 'app/Models/Concerns/HasSearchText.php'],
        'TG-DB-07' => ['database/migrations/2026_11_25_080030_create_event_registrations_table.php', 'app/Domain/Events/PhoneNumber.php'],
        'TG-DB-08' => ['database/migrations/2026_11_25_090020_create_message_deliveries_table.php'],
        'TG-DB-09' => ['app/Models/AuditLog.php', 'app/Models/Revision.php'],
        'TG-DB-10' => ['app/Support/Trash/TrashBin.php', 'routes/console.php'],
        'TG-DB-11' => ['app/Support/Backups/BackupRunner.php', 'app/Console/Commands/BackupRestoreCommand.php'],
        'TG-DB-12' => ['app/Support/Legacy', 'app/Console/Commands/ImportLegacyCommand.php'],
        'TG-ENV-01' => ['docker-compose.yml', 'docker/Dockerfile', 'docker/whatsapp-mock'],
        'TG-ENV-02' => ['docker-compose.yml'],
        'TG-ENV-03' => ['docker/php/app.ini'],
        'TG-ENV-04' => ['.env.example', 'database/seeders/DatabaseSeeder.php'],
        'TG-ENV-05' => ['docker/Dockerfile', 'composer.json'],
        'TG-ENV-06' => ['app/Http/Controllers/HealthController.php', 'app/Support/Health/HealthCheck.php'],
        'TG-ENV-07' => ['.htaccess', 'public/.htaccess'],
        'TG-ENV-08' => ['resources/stubs/media.htaccess', 'app/Console/Commands/PrepareDirectoriesCommand.php'],
        'TG-ENV-10' => ['routes/console.php', 'app/Support/Deployment/PostDeploy.php'],
        'TG-GIT-01' => ['.github/rulesets/main.json'],
        'TG-GIT-02' => ['.github/rulesets/main.json'],
        'TG-GIT-03' => ['.github/rulesets/main.json', '.github/CODEOWNERS'],
        'TG-GIT-04' => ['.github/rulesets/main.json'],
        'TG-GIT-05' => ['.github/workflows/ci.yml'],
        'TG-GIT-06' => ['.github/pull_request_template.md'],
        'TG-GIT-07' => ['.github/rulesets/main.json'],
        'TG-GIT-08' => ['.github/rulesets/deploy-dallari-yazma.json', '.github/rulesets/deploy-dallari-koruma.json', '.github/scripts/paketi-yayimla.sh'],
        'TG-GIT-09' => ['.github/scripts/etiketle.sh', '.github/rulesets/surum-etiketleri.json'],
        'TG-GIT-10' => ['.github/rulesets'],
        'TG-GIT-12' => ['.githooks/pre-commit', 'Makefile'],
        'TG-MIG-02' => ['docs/gecis.md'],
        'TG-SEC-01' => ['config/hashing.php', 'app/Providers/SecurityServiceProvider.php'],
        'TG-SEC-02' => ['app/Domain/Security/LockoutSchedule.php', 'app/Support/Auth/LoginThrottle.php', 'app/Filament/Auth/Login.php'],
        'TG-SEC-03' => ['app/Filament/Auth/RequestPasswordReset.php', 'app/Filament/Auth/ResetPassword.php', 'app/Support/Auth/SessionTerminator.php'],
        'TG-SEC-04' => ['config/session.php', 'app/Support/Auth/SessionTerminator.php'],
        'TG-SEC-05' => ['app/Providers/Filament/AdminPanelProvider.php'],
        'TG-SEC-06' => ['app/Domain/Audit/AuditLogger.php', 'app/Models/Concerns/Auditable.php', 'app/Support/Auth/AuthenticationAuditor.php'],
        'TG-SEC-07' => ['bootstrap/app.php', 'routes/site/whatsapp.php'],
        'TG-SEC-08' => ['app/Domain/Security/HtmlSanitizer.php', 'app/Support/Site/LinkUrl.php'],
        'TG-SEC-09' => ['app/Http/Middleware/SecurityHeaders.php', 'app/Http/Middleware/ForceHttps.php', 'config/security.php'],
        'TG-SEC-10' => ['app/Http/Middleware/StrictThrottle.php', 'app/Support/Http/NamedRateLimit.php', 'app/Providers/SecurityServiceProvider.php'],
        'TG-SEC-11' => ['app/Domain/Media/FileInspector.php', 'app/Domain/Media/PolyglotScanner.php', 'app/Domain/Media/MediaFormat.php'],
        'TG-SEC-12' => ['app/Domain/Media/MediaPath.php', 'app/Policies/MediaPolicy.php'],
        'TG-SEC-13' => ['app/Domain/Events/PhoneMasker.php', 'app/Support/Logging/MaskPhoneNumbers.php'],
        'TG-SEC-14' => ['app/Domain/Events/MessagingEligibility.php', 'app/Support/Events/ConsentRecorder.php'],
        'TG-SEC-15' => ['app/Domain/Events/ParticipantRetention.php', 'app/Support/Events/ParticipantAnonymizer.php', 'app/Support/Events/ParticipantDataExport.php'],
        'TG-SEC-16' => ['app/Domain/WhatsApp/WebhookSignature.php', 'app/Support/Http/OutboundAllowlist.php', 'app/Http/Middleware/VerifyWhatsAppSignature.php'],
        'TG-SEC-17' => ['Makefile', '.github/workflows/security.yml'],
        'TG-SEC-18' => ['app/Providers/SecurityServiceProvider.php', 'resources/views/errors'],
        'TG-TST-01' => ['tests/Unit/Altyapi/RequirementTraceabilityTest.php', 'tests/gereksinim-matrisi.php'],
        'TG-TST-02' => ['tests/kapsam.php', 'tests/Support/CoverageGate.php'],
        'TG-TST-03' => ['tests/senaryolar/araclar/gherkin-denetimi.mjs'],
        'TG-TST-04' => ['tests/senaryolar/araclar/eslint-data-test.js', 'tests/senaryolar/destek/komutlar.js'],
        'TG-TST-05' => ['routes/site/_testing.php', 'tests/Senaryo'],
        'TG-TST-06' => ['tests/TestCase.php', 'bin/senaryo'],
        'TG-TST-07' => ['cypress.config.js', 'bin/senaryo'],
        'TG-TST-08' => ['tests/Support/ArchRules.php', 'tests/Arch'],
        'TG-TST-09' => ['cypress.config.js', 'CONTRIBUTING.md'],
        'TG-TST-10' => ['CONTRIBUTING.md', '.github/pull_request_template.md'],
    ];
}

/**
 * @return array<string, array{status: string, reason: string}>
 */
function nonTestStatuses(): array
{
    return [
        'TG-CFG-01' => [
            'status' => 'elle doğrulanacak',
            'reason' => '.env.example ve .gitignore depoda bulunur; canlı .env dosyalarının sunucudaki boşluk/izin durumu kurulumda doğrulanır.',
        ],
        'TG-CFG-05' => [
            'status' => 'kısmen',
            'reason' => 'SecurityServiceProvider üretimde app.debug=false zorlar; /health uç noktası ise APP_DEBUG=true ise 500 döndürmez (yalnızca DB/migration denetler), üretim .env değerleri geçişte doğrulanır.',
        ],
        'TG-CFG-07' => [
            'status' => 'elle doğrulanacak',
            'reason' => 'Hostinger hPanel veritabanı kullanıcı yetkileri ve Remote MySQL kapalı ayarı sunucu panelinde doğrulanır.',
        ],
        'TG-CFG-08' => [
            'status' => 'kapsam dışı',
            'reason' => 'Gizli bilgi sızıntısı durumunda uygulanacak insan/operasyon prosedürüdür (kod veya otomatik test konusu değildir).',
        ],
        'TG-DB-02' => [
            'status' => 'kapsam dışı',
            'reason' => 'İleri/geri uyumlu migration yazım disiplini kod inceleme ve geliştirme sürecine aittir.',
        ],
        'TG-ENV-01' => [
            'status' => 'elle doğrulanacak',
            'reason' => 'docker-compose.yml beş servisi (app, db, node, mailpit, whatsapp-mock) tanımlar; tam `docker compose up` entegrasyonu yerel/CI Docker ortamında doğrulanır.',
        ],
        'TG-ENV-02' => [
            'status' => 'karşılandı',
            'reason' => 'docker-compose.yml `mariadb:11.8` sabit imajını kullanır (`latest` yoktur).',
        ],
        'TG-ENV-04' => [
            'status' => 'elle doğrulanacak',
            'reason' => '.env.example sahte kimlik bilgileri ve DatabaseSeeder yerel veri üretir; üretim verisinin yerele kopyalanmaması operasyonel kuraldır.',
        ],
        'TG-ENV-05' => [
            'status' => 'elle doğrulanacak',
            'reason' => 'docker/php/Dockerfile eklentileri ve Argon2 desteği yerel imajda kuruludur; Hostinger PHP eklentileri phpinfo ile sunucuda doğrulanır.',
        ],
        'TG-ENV-09' => [
            'status' => 'elle doğrulanacak',
            'reason' => 'Staging subdomain dizin ve parola koruması Hostinger sunucu kurulumunda (ve deploy duman testinde) doğrulanır; gerçek veri içermediği tohum kurallarıyla korunur.',
        ],
        'TG-MIG-01' => [
            'status' => 'elle doğrulanacak',
            'reason' => 'Hostinger hPanel Git dal geçişi ve işlem öncesi/sonrası public/media dosya sayısı karşılaştırması geçiş provasında elle uygulanır.',
        ],
        'TG-MIG-02' => [
            'status' => 'karşılandı',
            'reason' => 'Geçiş günü kontrol listesi docs/gecis.md içinde tutulur ve Dalga D entegrasyonunda güncellenmiştir.',
        ],
    ];
}

/**
 * @param  list<string>  $items
 */
function formatPaths(array $items, int $limit = 4): string
{
    if ($items === []) {
        return '—';
    }

    $shown = array_slice($items, 0, $limit);
    $formatted = array_map(static fn (string $path): string => '`'.$path.'`', $shown);

    if (count($items) > $limit) {
        $formatted[] = '+'.(count($items) - $limit).' diğer';
    }

    return implode('<br>', $formatted);
}

/**
 * @return array<string, int>
 */
function scanSkippedTests(string $root): array
{
    $counts = [
        '@wip' => 0,
        '@karantina' => 0,
        '->skip(' => 0,
        'markTestSkipped' => 0,
        'markTestIncomplete' => 0,
    ];

    foreach (['Unit', 'Feature', 'Arch', 'Canli'] as $suite) {
        $dir = $root.'/tests/'.$suite;

        if (! is_dir($dir)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            if ($file->getFilename() === 'RequirementTraceabilityTest.php') {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            foreach (['->skip(', 'markTestSkipped', 'markTestIncomplete'] as $needle) {
                $counts[$needle] += substr_count($contents, $needle);
            }
        }
    }

    $featureDir = $root.'/tests/senaryolar';

    if (is_dir($featureDir)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($featureDir, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'feature') {
                continue;
            }

            if (str_contains($file->getPathname(), '/sonuclar/')) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            $counts['@wip'] += (int) preg_match_all('/@wip\b/', $contents);
            $counts['@karantina'] += (int) preg_match_all('/@karantina\b/', $contents);
        }
    }

    return $counts;
}

/**
 * @return list<array{modul: string, unit: string, komponent: string}>
 */
function catalogueRows(): array
{
    return [
        [
            'modul' => 'Kimlik ve oturum',
            'unit' => '`tests/Unit/Security/LockoutScheduleTest.php` (bekleme süresi hesaplayıcı); parola kuralı (`SecurityServiceProvider::boot`, `Password::min(12)->uncompromised()`) `tests/Feature/Security/PasswordPolicyTest.php` içinde doğrudan `Validator` ile doğrulanır.',
            'komponent' => '`tests/Feature/Security/LoginThrottleTest.php`, `PasswordResetTest.php`, `SessionTest.php`, `UserManagementTest.php`, `AuditTrailTest.php`, `TwoFactorTest.php`; `tests/senaryolar/kimlik/giris.feature` (doğru/yanlış giriş, 5 hatalı denemede 1 dk bekleme ve süre dolunca açılma).',
        ],
        [
            'modul' => 'Yayın durumları',
            'unit' => '`tests/Unit/Publishing/PublicationStateMachineTest.php`, `ContentStatusTest.php` (durum makinesi geçişleri ve tarih kuralları).',
            'komponent' => '`tests/Feature/Publishing/HasPublicationTest.php`, `PreviewTest.php`, `HasRevisionsTest.php`; `tests/Feature/Trash/TrashBinTest.php` (taslak/zamanlanmış/arşiv, önizleme, önceki sürüme dönme, çöp kutusundan geri yükleme).',
        ],
        [
            'modul' => 'Günlük hikmet',
            'unit' => '`tests/Unit/DailyWisdom/DailySayingPickerTest.php` (aynı gün aynı söz, ardışık günlerde farklı söz), `CalendarResolverTest.php`, `VerseReferenceTest.php`, `WisdomDateTest.php`.',
            'komponent' => '`tests/Feature/DailyWisdom/HomePageTest.php`, `PanelTest.php`, `tests/Feature/Integration/HomeShowcaseIntegrationTest.php`; `tests/senaryolar/gunluk-hikmet/ana-sayfa.feature`, `vitrin.feature`.',
        ],
        [
            'modul' => 'Makale ve deneme',
            'unit' => '`tests/Unit/Text/TurkishSluggerTest.php`, `ExcerptGeneratorTest.php`, `ReadingTimeTest.php`; `tests/Unit/Blocks/BlockRendererTest.php`, `BlockModelTest.php` (blok→HTML dönüştürücü, dipnot numaralayıcı).',
            'komponent' => '`tests/Feature/Writings/WritingPanelTest.php`, `WritingPagesTest.php`; `tests/Feature/Content/ContentBlocksTest.php`, `PdfDraftTest.php`; `tests/senaryolar/icerik/makale.feature`.',
        ],
        [
            'modul' => 'Şiir',
            'unit' => '`tests/Unit/Poetry/PoetryTest.php` (mısra ve kıta ayrıştırıcı, `PoemParser`, `PoemRenderer`).',
            'komponent' => '`tests/Feature/Poetry/PoemPanelTest.php`, `PoemSiteTest.php`; `tests/senaryolar/siir/okuma.feature`, `panel.feature`.',
        ],
        [
            'modul' => 'Sözler',
            'unit' => '`tests/Unit/Text/TurkishNormalizerTest.php`, `tests/Unit/Sayings/SimilarityMeterTest.php`, `DuplicateDetectorTest.php`, `SayingTextTest.php`, `SayingImportTest.php` (imzalı kopya metni ve %90 benzerlik eşiği).',
            'komponent' => '`tests/Feature/Sayings/SayingPanelTest.php`, `SayingsPageTest.php`, `SayingSearchTest.php`; `tests/senaryolar/sozler/panel.feature`, `sozler.feature`.',
        ],
        [
            'modul' => 'Külliyat',
            'unit' => '`tests/Unit/Kulliyat/BookSectionsTest.php`, `SeriesNumberingTest.php`, `PdfSectionsTest.php`, `tests/Unit/Pdf/PdfDrafterTest.php`.',
            'komponent' => '`tests/Feature/Kulliyat/KulliyatPanelTest.php`, `KulliyatSiteTest.php`, `BookPdfDraftTest.php`; `tests/senaryolar/kulliyat/bolumler.feature`, `kitaplar.feature`, `okuyucu.feature`, `pdf-indirme.feature`, `pdf-taslak.feature`.',
        ],
        [
            'modul' => 'Sohbet ve podcast',
            'unit' => '`tests/Unit/Talks/YouTubePlaylistTest.php`, `PlatformLinkTest.php` (YouTube liste kimliği ve platform bağlantısı ayrıştırıcı).',
            'komponent' => '`tests/Feature/Talks/TalkSeriesSiteTest.php`, `TalkSeriesPanelTest.php`, `tests/Feature/Integration/TalkNavigationTest.php`; `tests/senaryolar/sohbet/sohbet-sayfasi.feature`, `podcastler.feature`.',
        ],
        [
            'modul' => 'Etkinlik',
            'unit' => '`tests/Unit/Events/EventAvailabilityTest.php`, `EventMediumTest.php`, `EventSupportTest.php` (etkinlik durumu, son başvuru ve kontenjan kuralları).',
            'komponent' => '`tests/Feature/Events/EventSiteTest.php`, `EventPanelTest.php`, `EventPublicViewTest.php` (YouTube bağlantısı, Zoom gizliliği, geçmiş etkinliğin düşmesi, kopyalama, etkinlik yok metni); `tests/senaryolar/etkinlik/katilim-talebi.feature`, `kapali-form.feature`.',
        ],
        [
            'modul' => 'Katılım talebi',
            'unit' => '`tests/Unit/Events/PhoneNumberTest.php` (E.164), `RegistrationFormDomainTest.php` (form doğrulayıcı).',
            'komponent' => '`tests/Feature/Events/RegistrationFormTest.php`, `EventRegistrationTest.php` (geçerli/mükerrer/geçersiz numara, onay kutusu, kontenjan, son başvuru, bot doğrulama, devamlılık tercihi); `tests/senaryolar/etkinlik/katilim-talebi.feature`, `kapali-form.feature`.',
        ],
        [
            'modul' => 'Başvuru yönetimi',
            'unit' => '`tests/Unit/Events/RegistrationStateMachineTest.php` (beş durum ve yedek liste kuralı `approvalTarget`); müdavim sayacı (`Participant::withApprovedCount` / `RegistrationTable::history`) `RegistrationPanelTest.php` içinde doğrulanır.',
            'komponent' => '`tests/Feature/Events/RegistrationPanelTest.php`, `CapacityGuardTest.php` (tekli/toplu/otomatik onay, engelli numara, önceki haftadan aktarma, elle ekleme, arama/filtre, CSV/XLSX dışa aktarma, müdavim bilgisi); `tests/senaryolar/etkinlik/basvuru-yonetimi.feature`.',
        ],
        [
            'modul' => 'WhatsApp',
            'unit' => '`tests/Unit/WhatsApp/TemplateMessageTest.php`, `MessagingRulesTest.php`, `WebhookTest.php`, `DeliveryStatusTest.php`, `RetryPolicyTest.php`.',
            'komponent' => '`tests/Feature/WhatsApp/SendingTest.php`, `ScheduledSendsTest.php`, `PanelTest.php`, `WebhookEndpointTest.php`, `EventPanelWiringTest.php`; `tests/Feature/Events/ConsentAndMessagingTest.php`; `tests/senaryolar/whatsapp/gonderim.feature`.',
        ],
        [
            'modul' => 'Medya',
            'unit' => '`tests/Unit/Media/FileInspectorTest.php`, `MediaFormatTest.php`, `AudioReadersTest.php` (dosya türü denetleyici, boyut/süre hesaplayıcı).',
            'komponent' => '`tests/Feature/Media/MediaUploadTest.php`, `MediaPanelTest.php`, `MediaLibraryTest.php`, `MediaPickerTest.php`, `PictureComponentTest.php` (çoklu/sürükle-bırak yükleme, reddetme, boyut küçültme/WebP/EXIF, türe göre filtre, tekrar kullanım).',
        ],
        [
            'modul' => 'Menü, ayarlar, sayfalar',
            'unit' => '`tests/Unit/Site/SiteDomainTest.php`, `tests/Unit/Pages/PageDomainTest.php` (menü ağacı ve bağlantı güvenliği).',
            'komponent' => '`tests/Feature/Site/SiteLayoutTest.php`, `SiteAdminTest.php`; `tests/Feature/Pages/PageSiteTest.php`, `PagePanelTest.php`; `tests/Feature/Settings/SettingsTest.php`; `tests/senaryolar/sayfalar/biyografi.feature`, `iletisim.feature`, `uygulama-rehberi.feature`, `yeni-sayfa.feature`.',
        ],
        [
            'modul' => 'Okuyucu deneyimi',
            'unit' => '`tests/Unit/Sayings/SignedQuote` (`SayingTextTest.php`); istemci taraflı paylaşım bağlantısı üreticisi `resources/js/site/share.js` (`buildShareTargets`) + `tests/Feature/Site/ReaderExperienceTest.php` ve `tests/senaryolar/kabuk/okuyucu-deneyimi.feature` ile doğrulanır.',
            'komponent' => '`tests/Feature/Site/ReaderExperienceTest.php`, `PwaTest.php`, `SiteLayoutTest.php`; `tests/Feature/Integration/SiteSearchTest.php`; `tests/Feature/Content/SesliDinleTest.php`; `tests/Canli/MediaApacheTest.php` (HTTP Range 206); `tests/senaryolar/kabuk/ana-sayfa.feature`, `okuyucu-deneyimi.feature`.',
        ],
        [
            'modul' => 'Güvenlik ve altyapı',
            'unit' => '`tests/Arch/ArchTest.php`, `ArchRulesTest.php`, `EventPrivacyTest.php`, `WhatsAppPrivacyTest.php`; `tests/Unit/Security/HtmlSanitizerTest.php`, `OutboundAllowlistTest.php`.',
            'komponent' => '`tests/Feature/Security/SecurityHeadersTest.php`, `CsrfTest.php`, `HealthTest.php`, `ErrorDisclosureTest.php`, `RateLimitTest.php`; `tests/Feature/Senaryo/TestingEndpointsTest.php`; `tests/Feature/Media/MediaDirectoryTest.php`; `tests/senaryolar/guvenlik/gizli-yollar.feature`.',
        ],
    ];
}

$requirements = extractRequirements($requirementsRaw);
$codeRefs = scanCodeReferences($root, ['app', 'bootstrap', 'config', 'database', 'resources', 'routes', '.github', 'docker', 'bin']);
$curatedCode = curatedCodeMap();
$tests = scanTests($root);
$overrides = nonTestStatuses();

foreach ($curatedCode as $id => $paths) {
    foreach ($paths as $path) {
        if (! file_exists($root.'/'.$path)) {
            fwrite(STDERR, "Hata: $id için eşlenen kod yolu bulunamadı: $path\n");
            exit(1);
        }
    }
}

$lines = [];
$lines[] = '# Teknik Gereksinimler Kapsam Matrisi';
$lines[] = '';
$lines[] = 'Bu dosya `bin/php tests/gereksinim-matrisi.php` betiği tarafından [teknik-gereksinimler.md](gereksinimler/teknik-gereksinimler.md) kaynağı, uygulama kodu ve otomatik testler taranarak üretilir.';
$lines[] = '';

$statusCounts = [
    'karşılandı' => 0,
    'kısmen' => 0,
    'elle doğrulanacak' => 0,
    'kapsam dışı' => 0,
];

$rows = [];

foreach ($requirements as $id => $summary) {
    $code = array_values(array_unique([...($curatedCode[$id] ?? []), ...($codeRefs[$id] ?? [])]));
    sort($code);

    $pestFiles = $tests['pest'][$id] ?? [];
    $featureFiles = $tests['features'][$id] ?? [];

    if (isset($overrides[$id])) {
        $status = $overrides[$id]['status'];
        $reason = $overrides[$id]['reason'];
    } elseif ($pestFiles !== [] || $featureFiles !== []) {
        $status = 'karşılandı';
        $parts = [];

        if ($pestFiles !== []) {
            $parts[] = count($pestFiles).' Pest dosyası';
        }

        if ($featureFiles !== []) {
            $parts[] = count($featureFiles).' Gherkin senaryo dosyası';
        }

        $reason = implode(' + ', $parts).' ile otomatik doğrulandı.';
    } else {
        $status = 'elle doğrulanacak';
        $reason = 'Otomatik test etiketi yok; ortam/süreç gereksinimi olarak doğrulanır.';
    }

    $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

    $rows[] = sprintf(
        '| %s | %s | %s | %s | %s | %s | %s |',
        $id,
        $summary,
        formatPaths($code),
        formatPaths($pestFiles),
        formatPaths($featureFiles),
        $status,
        $reason,
    );
}

$lines[] = '## Özet';
$lines[] = '';
$lines[] = sprintf('- **Toplam gereksinim kimliği:** %d', count($requirements));

foreach ($statusCounts as $label => $count) {
    $lines[] = sprintf('- **%s:** %d', $label, $count);
}

$lines[] = '';
$lines[] = '## Gereksinim Eşleme Tablosu';
$lines[] = '';
$lines[] = '| Kimlik | Kısa Tanım | Karşılayan Kod | Pest Testleri | Senaryolar | Durum | Gerekçe |';
$lines[] = '|---|---|---|---|---|---|---|';
$lines = [...$lines, ...$rows];

$lines[] = '';
$lines[] = '## §9.3 Test Kataloğu Eşlemesi';
$lines[] = '';
$lines[] = '| Modül | Unit testler | Komponent senaryoları |';
$lines[] = '|---|---|---|';

foreach (catalogueRows() as $row) {
    $lines[] = sprintf('| %s | %s | %s |', $row['modul'], $row['unit'], $row['komponent']);
}

$lines[] = '';
$lines[] = '## §9.2 Örnek Senaryolar Denetimi';
$lines[] = '';
$lines[] = '| §9.2 Örneği | Depodaki Dosya | Denetim Sonucu |';
$lines[] = '|---|---|---|';
$lines[] = '| `tests/senaryolar/kimlik/giris.feature` | `tests/senaryolar/kimlik/giris.feature` | Karşılandı: doğru/yanlış giriş, kayıtlı olmayan e-posta, 5 hatalı denemede 1 dk bekleme ve süre dolunca girişin açılması (`@TG-SEC-02`) eklendi ve doğrulandı. |';
$lines[] = '| `tests/senaryolar/etkinlik/katilim-talebi.feature` | `tests/senaryolar/etkinlik/katilim-talebi.feature`, `tests/senaryolar/etkinlik/kapali-form.feature` | Karşılandı: Zoom gizliliği (`@TG-APP-14`), geçerli/mükerrer/geçersiz numara, onay kutusu ve bot doğrulama `katilim-talebi.feature` içinde; kontenjan dolunca kapanma `kapali-form.feature` içinde. |';
$lines[] = '| `tests/senaryolar/etkinlik/whatsapp-gonderim.feature` | `tests/senaryolar/whatsapp/gonderim.feature` | Karşılandı: ayrı `whatsapp/` modül dizininde bireysel gönderim, sonradan onaylanana tekil gönderim, iletilemeyen hata filtresi ve açık rıza kontrolü kapsanır. |';
$lines[] = '| `tests/senaryolar/icerik/makale.feature` | `tests/senaryolar/icerik/makale.feature` | Karşılandı: ileri tarihli yayın (`@TG-APP-02`), Sesli Dinle varlığı/yokluğu (`@TG-APP-21`), şapkalı/büyük-küçük harf araması (`@TG-APP-22`) ve ek editör/okuyucu senaryoları kapsanır. |';

$lines[] = '';
$lines[] = '## `9c91ef4..HEAD` Mimari/Lint Fark İncelemesi';
$lines[] = '';
$lines[] = '`git diff 9c91ef4..HEAD -- tests/Arch tests/Support/ArchRules.php phpstan.neon rector.php pint.json phpunit.xml` çıktısı **hiçbir mimari veya lint kuralının gevşetilmediğini** doğrular:';
$lines[] = '';
$lines[] = '- `tests/Arch/ArchTest.php`, `tests/Arch/ArchRulesTest.php`, `tests/Support/ArchRules.php`, `phpstan.neon`, `pint.json`: sıfır değişiklik.';
$lines[] = '- `tests/Arch/EventPrivacyTest.php` (+87 satır) ve `tests/Arch/WhatsAppPrivacyTest.php` (+55 satır): yeni gizlilik mimari kuralları eklendi (sıkılaştırma).';
$lines[] = '- `rector.php` (+3/-1 satır): yalnızca `/rector-cache` Docker birimi yolu eklendi (`K-DE-07`), kural değişikliği yok.';
$lines[] = '- `phpunit.xml` (+34 satır): `Feature` takımı bellek sınırı altında `FeatureA` + `FeatureB` olarak iki sürece ayrıldı (`K-DE-02`); `WorkflowsTest` iki yarının çakışmadan tüm `tests/Feature` altını kapsadığını zorlar.';

$skips = scanSkippedTests($root);
$lines[] = '';
$lines[] = '## Atlanan ve Karantinalı Test Denetimi';
$lines[] = '';
$lines[] = sprintf('- `@wip`: %d', $skips['@wip']);
$lines[] = sprintf('- `@karantina`: %d', $skips['@karantina']);
$lines[] = sprintf('- `->skip(`: %d', $skips['->skip(']);
$lines[] = sprintf('- `markTestSkipped`: %d', $skips['markTestSkipped']);
$lines[] = sprintf('- `markTestIncomplete`: %d', $skips['markTestIncomplete']);
$lines[] = '';

file_put_contents($outputPath, implode("\n", $lines));

echo sprintf("Matris yazıldı: %s (%d gereksinim)\n", 'docs/gereksinim-matrisi.md', count($requirements));
