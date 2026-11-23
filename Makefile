# Yerel komutlar CI ile aynıdır (TG-CI-08): make lint, make test, make senaryo.
# Her komut Docker'da çalışır; yerelde PHP veya Node gerekmez (bkz. bin/).

.DEFAULT_GOAL := help
.PHONY: help up down env install lint lint-php lint-ui lint-meta test test-unit test-component senaryo fresh build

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

lint-meta: ## composer validate ve public/media altında izlenen dosya denetimi (TG-CI-09)
	bin/composer validate --strict --no-check-publish
	@if [ -n "$$(git ls-files public/media)" ]; then \
		echo "Hata: public/media altında Git'te izlenen dosya var (TG-CI-09):"; \
		git ls-files public/media; \
		exit 1; \
	fi

test: ## Tüm Pest testleri (worktree'ye özel test veritabanında)
	bin/test

test-unit: ## Unit ve mimari testler
	bin/test --testsuite=Unit,Arch

test-component: ## Komponent (feature) testleri, gerçek MariaDB ile
	bin/test --testsuite=Feature

senaryo: ## Cypress + Türkçe Cucumber senaryoları (Dalga B4'te eklenecek)
	@echo "TODO: Cypress senaryo altyapısı Dalga B4'te kurulacak (tests/senaryolar/)."

fresh: ## Yerel veritabanını sıfırlar ve tohumlar
	bin/artisan migrate:fresh --seed

build: ## Ön yüz varlıklarını derler (public/build)
	bin/npm run build
