#!/usr/bin/env bash
# deploy.yml adım 6 ve 8 (TG §10.3): sitenin /health yanıtında yeni commit kimliği görünene kadar bekler
# (Hostinger git pull + dakikalık cron'daki deploy sonrası adımlar). /health 200 dönmeli ve RELEASE'teki
# commit kimliğini içermelidir (TG-ENV-06, TG-CFG-05: APP_DEBUG=true ise /health 500 döner).
# Ortam: TEMEL_KIMLIK ("kullanıcı:parola", parola korumalı hazırlık ortamı için, isteğe bağlı).
# Kullanım: saglik-bekle.sh <site-adresi> <sha> [saniye=300]
set -euo pipefail

site="${1:?site adresi gerekli}"
sha="${2:?commit kimliği gerekli}"
if [[ ! "$sha" =~ ^[0-9a-f]{40}$ ]]; then
    echo "::error::Geçersiz commit kimliği (40 karakterlik hex bekleniyor): $sha"
    exit 1
fi

deadline=$((SECONDS + ${3:-300}))
auth=()
if [ -n "${TEMEL_KIMLIK:-}" ]; then
    auth=(-u "$TEMEL_KIMLIK")
fi

body=""
while [ "$SECONDS" -lt "$deadline" ]; do
    if body="$(curl -fsS --max-time 10 ${auth[@]+"${auth[@]}"} "${site%/}/health" 2>&1)" && grep -q "$sha" <<<"$body"; then
        echo "Sağlık denetimi geçti: ${site%/}/health → $sha"
        exit 0
    fi
    echo "Bekleniyor: ${site%/}/health henüz $sha değil."
    sleep 10
done

echo "::error::${site%/}/health 5 dakikada $sha sürümünü göstermedi. Son yanıt: ${body:0:500}"
exit 1
