#!/usr/bin/env bash
# deploy.yml adım 1 (TG §10.3): commit için ci.yml ve security.yml çalıştırmalarının (push olayı) yeşil
# bittiğini doğrular. Çalıştırma henüz yoksa veya sürüyorsa bekler (en çok BEKLEME_SN, varsayılan 3600).
# Ortam: GH_TOKEN (actions: read), REPO (sahip/ad). Kullanım: is-akislarini-bekle.sh <sha>
set -euo pipefail

sha="${1:?commit kimliği gerekli}"
deadline=$((SECONDS + ${BEKLEME_SN:-3600}))

for workflow in ci.yml security.yml; do
    while :; do
        line="$(gh api "repos/$REPO/actions/workflows/$workflow/runs?head_sha=$sha&event=push&per_page=20" \
            --jq '.workflow_runs | sort_by(.created_at) | last | if . == null then "yok" else [.status, (.conclusion // "-"), .html_url] | join(" ") end')"
        read -r status conclusion url <<<"$line"

        if [ "$status" = "completed" ]; then
            if [ "$conclusion" = "success" ]; then
                echo "$workflow yeşil: $url"
                break
            fi
            echo "::error::$workflow bu commit için başarısız ($conclusion): $url"
            exit 1
        fi

        if [ "$SECONDS" -ge "$deadline" ]; then
            echo "::error::$workflow için bekleme süresi doldu (durum: $status)."
            exit 1
        fi

        echo "$workflow bekleniyor (durum: $status)..."
        sleep 30
    done
done
