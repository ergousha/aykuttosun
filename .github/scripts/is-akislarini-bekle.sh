#!/usr/bin/env bash
# deploy.yml adım 1 (TG §10.3): commit için ci.yml ve security.yml çalıştırmalarının (push olayı) yeşil
# bittiğini doğrular. İki iş akışı tek döngüde denetlenir; biri başarısız olursa diğeri beklenmeden
# hemen hata verilir. Çalıştırma henüz yoksa veya sürüyorsa bekler (en çok BEKLEME_SN, varsayılan 3600).
# Ortam: GH_TOKEN (actions: read), REPO (sahip/ad). Kullanım: is-akislarini-bekle.sh <sha>
set -euo pipefail

sha="${1:?commit kimliği gerekli}"
if [[ ! "$sha" =~ ^[0-9a-f]{40}$ ]]; then
    echo "::error::Geçersiz commit kimliği (40 karakterlik hex bekleniyor): $sha"
    exit 1
fi

deadline=$((SECONDS + ${BEKLEME_SN:-3600}))
interval="${ARALIK_SN:-10}"

query_workflow() {
    local workflow="$1" attempt line
    for attempt in 1 2 3; do
        if line="$(gh api "repos/$REPO/actions/workflows/$workflow/runs?head_sha=$sha&event=push&per_page=20" \
            --jq '.workflow_runs | sort_by(.created_at) | last | if . == null then "yok" else [.status, (.conclusion // "-"), .html_url] | join(" ") end' 2>/dev/null)"; then
            printf '%s' "$line"
            return 0
        fi
        sleep "$attempt"
    done
    return 1
}

ci_done=0
security_done=0

while :; do
    for workflow in ci.yml security.yml; do
        if [ "$workflow" = "ci.yml" ] && [ "$ci_done" = "1" ]; then
            continue
        fi
        if [ "$workflow" = "security.yml" ] && [ "$security_done" = "1" ]; then
            continue
        fi

        if ! line="$(query_workflow "$workflow")"; then
            echo "Uyarı: $workflow durumu geçici olarak alınamadı, yeniden denenecek..."
            continue
        fi

        read -r status conclusion url <<<"$line"

        if [ "$status" = "completed" ]; then
            if [ "$conclusion" = "success" ]; then
                echo "$workflow yeşil: $url"
                if [ "$workflow" = "ci.yml" ]; then
                    ci_done=1
                else
                    security_done=1
                fi
                continue
            fi
            echo "::error::$workflow bu commit için başarısız ($conclusion): $url"
            exit 1
        fi
    done

    if [ "$ci_done" = "1" ] && [ "$security_done" = "1" ]; then
        break
    fi

    if [ "$SECONDS" -ge "$deadline" ]; then
        echo "::error::ci.yml/security.yml için bekleme süresi doldu."
        exit 1
    fi

    echo "ci.yml ve security.yml bekleniyor..."
    sleep "$interval"
done
