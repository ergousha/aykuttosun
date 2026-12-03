#!/usr/bin/env bash
# TG-GIT-09: üretime çıkan her deploy main'de vYYYY.AA.GG-N biçiminde etiketlenir (tarih İstanbul saatiyle,
# N o günün sıra numarası) ve otomatik sürüm notuyla GitHub Release oluşturulur.
# Yeniden çalıştırmada (PUBLISHED=false ve bu commit zaten etiketliyse) aynı commit'e mükerrer etiket basılmaz.
# Ortam: GH_TOKEN (contents: write), REPO, PUBLISHED (isteğe bağlı, varsayılan true). Kullanım: etiketle.sh <sha>
set -euo pipefail

sha="${1:?commit kimliği gerekli}"
if [[ ! "$sha" =~ ^[0-9a-f]{40}$ ]]; then
    echo "::error::Geçersiz commit kimliği (40 karakterlik hex bekleniyor): $sha"
    exit 1
fi

if [ "${PUBLISHED:-true}" = "false" ]; then
    existing="$(gh api "repos/$REPO/git/matching-refs/tags/v" \
        --jq "[.[] | select(.object.sha == \"$sha\") | .ref | sub(\"^refs/tags/\"; \"\")] | last // empty")"
    if [ -n "$existing" ]; then
        echo "Bu commit zaten etiketli ($existing); yeni sürüm etiketi atlandı."
        echo "tag=$existing" >>"${GITHUB_OUTPUT:-/dev/null}"
        exit 0
    fi
fi

day="$(TZ=Europe/Istanbul date +%Y.%m.%d)"
last="$(gh api "repos/$REPO/git/matching-refs/tags/v$day-" --jq '[.[].ref | capture("-(?<n>[0-9]+)$").n | tonumber] | max // 0')"
tag="v$day-$((last + 1))"

gh release create "$tag" --repo "$REPO" --target "$sha" --title "$tag" --generate-notes
echo "Etiket: $tag → $sha"
echo "tag=$tag" >>"${GITHUB_OUTPUT:-/dev/null}"
