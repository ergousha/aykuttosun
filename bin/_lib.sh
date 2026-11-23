# shellcheck shell=bash
# bin/* betiklerinin ortak yardımcıları. Doğrudan çalıştırılmaz; `source` edilir.
#
# İlkeler
# - Her PHP/Composer/Node komutu Docker içinde çalışır (yerelde PHP yoktur).
# - Çalışılan git kökü (worktree olabilir) konteynere AYNI mutlak yolla bağlanır; sabit yol yoktur.
#   Böylece betikler bu deponun herhangi bir worktree'sinden çalışır ve hata mesajlarındaki yollar
#   ana makinedekiyle aynıdır.
# - Konteynerler `aykuttosun` ağına katılır; veritabanına `db`, e-postaya `mailpit` adıyla ulaşılır.

set -euo pipefail

AT_PROJECT="aykuttosun"
AT_NETWORK="aykuttosun"
AT_APP_IMAGE="${AT_APP_IMAGE:-aykuttosun-app:dev}"
AT_NODE_IMAGE="${AT_NODE_IMAGE:-node:24-alpine}"
AT_DB_CONTAINER="${AT_DB_CONTAINER:-aykuttosun-db-1}"

AT_TOP="$(git rev-parse --show-toplevel 2>/dev/null)" || {
    echo "Hata: bir git deposu (veya worktree) içinde çalıştırın." >&2
    exit 1
}

# Çalışma dizini: kökün içindeysek bulunduğumuz dizin, değilse kök.
case "$PWD/" in
    "$AT_TOP"/*) AT_WORKDIR="$PWD" ;;
    *) AT_WORKDIR="$AT_TOP" ;;
esac

at_compose() {
    docker compose --project-name "$AT_PROJECT" --project-directory "$AT_TOP" -f "$AT_TOP/docker-compose.yml" "$@"
}

# Ağ yoksa Compose ile oluşturulur (elle `docker network create` yapılırsa Compose etiket hatası verir).
at_ensure_network() {
    if ! docker network inspect "$AT_NETWORK" >/dev/null 2>&1; then
        at_compose up --no-start db >/dev/null 2>&1 || at_compose up --no-start db
    fi
}

at_ensure_app_image() {
    if ! docker image inspect "$AT_APP_IMAGE" >/dev/null 2>&1; then
        echo "Uygulama imajı ($AT_APP_IMAGE) yok, derleniyor..." >&2
        at_compose build app >&2
    fi
}

# Paylaşılan db servisinin sağlıklı olmasını bekler; çalışmıyorsa başlatır.
at_ensure_db() {
    local status
    status="$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$AT_DB_CONTAINER" 2>/dev/null || true)"
    if [ "$status" != "healthy" ]; then
        at_compose up -d --wait db >&2
    fi
}

# Konteyner bayrakları: TTY varsa -t, her zaman -i (boru hattı desteklensin).
at_tty_flags() {
    if [ -t 0 ] && [ -t 1 ]; then
        echo "-it"
    else
        echo "-i"
    fi
}

# Ortak `docker run` bağları: git kökü aynı yolla, worktree ise ortak .git dizini de.
at_mount_flags() {
    local common
    common="$(git -C "$AT_TOP" rev-parse --path-format=absolute --git-common-dir)"
    AT_MOUNTS=(-v "$AT_TOP:$AT_TOP" -w "$AT_WORKDIR")
    case "$common/" in
        "$AT_TOP"/*) ;;
        *) AT_MOUNTS+=(-v "$common:$common") ;;
    esac
    if [ "$(uname -s)" = "Linux" ]; then
        AT_MOUNTS+=(--user "$(id -u):$(id -g)" -e HOME=/tmp)
    fi
}

# PHP konteyneri. $1 = "runtime" (disable_functions etkin) veya "tools" (etkin değil).
at_php_run() {
    local mode="$1"
    shift
    at_ensure_network
    at_ensure_app_image
    at_mount_flags
    local args=(
        --rm "$(at_tty_flags)"
        --network "$AT_NETWORK"
        "${AT_MOUNTS[@]}"
        -v "$AT_TOP/docker/php/app.ini:/usr/local/etc/php/conf.d/zz-app.ini:ro"
        -v "$AT_TOP/docker/php/tools.ini:/usr/local/etc/php/conf.d-tools/zz-tools.ini:ro"
        -v "aykuttosun-composer-cache:/composer/cache"
        -e "GIT_CONFIG_COUNT=1" -e "GIT_CONFIG_KEY_0=safe.directory" -e "GIT_CONFIG_VALUE_0=*"
    )
    if [ "$mode" = "tools" ]; then
        args+=(-e "PHP_INI_SCAN_DIR=/usr/local/etc/php/conf.d-tools")
    fi
    if [ -n "${AT_EXTRA_ENV+x}" ]; then
        args+=("${AT_EXTRA_ENV[@]}")
    fi
    exec docker run "${args[@]}" "$AT_APP_IMAGE" "$@"
}

at_node_run() {
    at_ensure_network
    at_mount_flags
    exec docker run --rm "$(at_tty_flags)" \
        --network "$AT_NETWORK" \
        "${AT_MOUNTS[@]}" \
        -v "aykuttosun-npm-cache:/root/.npm" \
        -e "npm_config_update_notifier=false" \
        "$AT_NODE_IMAGE" "$@"
}

# test_<git kökünün adı>: küçük harf, [a-z0-9_] dışı karakterler '_', en fazla 64 karakter.
at_test_db_name() {
    local base
    base="$(basename "$AT_TOP" | tr '[:upper:]' '[:lower:]' | tr -c 'a-z0-9_\n' '_')"
    base="${base%$'\n'}"
    printf 'test_%s' "$base" | cut -c1-64
}
