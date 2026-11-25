# Yerel komutlar CI ile aynıdır (TG-CI-08): make lint, make test, make senaryo.
# Her komut Docker'da çalışır; yerelde PHP veya Node gerekmez (bkz. bin/).

.DEFAULT_GOAL := help
.PHONY: help up down env install hooks lint lint-php lint-ui lint-meta test test-unit test-component kapsam migrate-roundtrip senaryo audit secrets package fresh build

help: ## Komutları listeler
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  make %-15s %s\n", $$1, $$2}'

up: ## Tüm servisleri derleyip arka planda başlatır (app, db, node, mailpit, whatsapp-mock)
	docker compose up -d --build --wait

down: ## Servisleri durdurur (veritabanı birimi korunur)
	docker compose down

env: ## .env yoksa .env.example'dan oluşturur ve APP_KEY üretir
	@if [ ! -f .env ]; then \
		awk -v key="base64:$$(openssl rand -base64 32)" '/^APP_KEY=/ { print "APP_KEY=" key; next } { print }' .env.example > .env; \
		echo ".env oluşturuldu."; \
	fi

install: env ## Bağımlılıkları kurar, dizinleri hazırlar ve migration'ları çalıştırır
	bin/composer install --no-interaction
	bin/npm ci --no-audit --no-fund
	bin/artisan app:prepare-directories
	bin/artisan migrate --force

lint: lint-meta lint-php lint-ui ## Tüm statik denetimler

lint-php: ## Pint, PHPStan (Larastan seviye 8), Rector kuru koşum
	bin/tool pint --test
	bin/tool phpstan analyse --no-progress --memory-limit=1G
	bin/tool rector process --dry-run --no-progress-bar

lint-ui: ## ESLint, Prettier (Blade dahil), Stylelint
	bin/npm run --silent lint

lint-meta: ## composer validate, public/media denetimi (TG-CI-09), actionlint, zizmor, Gherkin denetimi, bin/test süreç planı
	bin/composer validate --strict --no-check-publish
	@if [ -n "$$(git ls-files public/media)" ]; then \
		echo "Hata: public/media altında Git'te izlenen dosya var (TG-CI-09):"; \
		git ls-files public/media; \
		exit 1; \
	fi
	bin/workflow-lint
	bin/npm run --silent lint:gherkin
	bin/test-plan-check

test: test-unit test-component kapsam ## CI ile aynı: unit + komponent testleri, migration gidiş-dönüşü, kapsam eşiği

test-unit: ## Unit (kapsam: coverage/unit.xml) ve mimari testler, ayrı süreçlerde (K-D0-09)
	bin/test --testsuite=Unit --coverage-clover=coverage/unit.xml
	bin/test --testsuite=Arch

test-component: ## Komponent (feature) testleri iki süreçte (K-DE-02), gerçek MariaDB ile (kapsam: coverage/feature-a.xml, feature-b.xml) + migration gidiş-dönüşü
	bin/test --testsuite=FeatureA --coverage-clover=coverage/feature-a.xml
	bin/test --testsuite=FeatureB --coverage-clover=coverage/feature-b.xml
	bin/migrate-roundtrip

kapsam: ## Satır kapsamı eşiği: genel %80, app/Domain %90 (TG-TST-02)
	bin/php tests/kapsam.php coverage/unit.xml coverage/feature-a.xml coverage/feature-b.xml

migrate-roundtrip: ## migrate:fresh --seed, migrate:rollback, migrate (TG-DB-03)
	bin/migrate-roundtrip

GORUNUM ?= hepsi
senaryo: ## Cypress + Türkçe Cucumber senaryoları, mobil ve masaüstü (GORUNUM=masaustu|mobil|hepsi)
	bin/senaryo --gorunum $(GORUNUM)

audit: ## Bağımlılık açıkları: yüksek veya kritik açıkta başarısız (TG-SEC-17)
	bin/composer audit --locked --abandoned=report --ignore-severity=low --ignore-severity=medium
	bin/npm audit --audit-level=high

secrets: ## Tüm Git geçmişinde gizli bilgi taraması (gitleaks, TG-CFG-06)
	bin/gitleaks git --redact --no-banner

package: ## Deploy paketini derler ve doğrular: kaynak + vendor (dev yok) + public/build + RELEASE
	bin/build-package "$$(mktemp -d)/paket"

hooks: ## Git pre-commit kancalarını kurar: Pint, ESLint, gitleaks (TG-GIT-12)
	git config core.hooksPath .githooks
	@echo "Kancalar etkin (.githooks). Kaldırmak için: git config --unset core.hooksPath"

fresh: ## Yerel veritabanını sıfırlar ve tohumlar
	bin/artisan migrate:fresh --seed

build: ## Ön yüz varlıklarını derler (public/build)
	bin/npm run build
