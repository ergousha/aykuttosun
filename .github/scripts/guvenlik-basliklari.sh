#!/usr/bin/env bash
# Canlı sitede güvenlik başlıkları denetimi (TG-SEC-09, nightly.yml). Kullanım: guvenlik-basliklari.sh <site>
set -euo pipefail

site="${1:?site adresi gerekli}"
base="${site%/}"
headers="$(curl -4 -fsS --connect-timeout 10 --max-time 20 --retry 3 --retry-delay 2 --retry-connrefused -D - -o /dev/null "${base}/" | tr -d '\r' | tr '[:upper:]' '[:lower:]')"
fail=0

need() {
    local description="$1" pattern="$2"
    if grep -Eq "$pattern" <<<"$headers"; then
        echo "✓ $description"
    else
        echo "::error::Eksik veya hatalı: $description"
        fail=1
    fi
}

need "Strict-Transport-Security en az 1 yıl" '^strict-transport-security: .*max-age=(3[1-9][0-9]{6}|[4-9][0-9]{7}|[0-9]{9,})'
need "Content-Security-Policy nonce tabanlı" "^content-security-policy: .*'nonce-"
need "CSP frame-ancestors 'none'" "^content-security-policy: .*frame-ancestors 'none'"
need "X-Content-Type-Options: nosniff" '^x-content-type-options: nosniff'
need "Referrer-Policy: strict-origin-when-cross-origin" '^referrer-policy: strict-origin-when-cross-origin'

if grep -Eq '^(x-powered-by|server: .*[0-9])' <<<"$headers"; then
    echo "::error::Sunucu veya PHP sürüm bilgisi ifşa ediliyor (X-Powered-By / Server)."
    fail=1
fi

set +e
http_status="$(curl -4 -sS --connect-timeout 10 --max-time 20 --retry 3 --retry-delay 2 --retry-connrefused -o /dev/null -w '%{http_code}' "http://${base#https://}/")"
http_rc=$?
set -e
if [ "$http_rc" -ne 0 ]; then
    if [ "$fail" -ne 0 ]; then
        exit "$fail"
    fi
    exit "$http_rc"
fi
case "$http_status" in
    301 | 308) echo "✓ HTTP → HTTPS yönlendirmesi ($http_status)" ;;
    *) echo "::error::HTTP isteği HTTPS'e kalıcı yönlendirilmiyor (durum $http_status)."; fail=1 ;;
esac

exit "$fail"
