#!/usr/bin/env bash
# TG-GIT-09: üretime çıkan her deploy main'de vYYYY.AA.GG-N biçiminde etiketlenir (tarih İstanbul saatiyle,
# N o günün sıra numarası) ve otomatik sürüm notuyla GitHub Release oluşturulur.
# Ortam: GH_TOKEN (contents: write), REPO. Kullanım: etiketle.sh <sha>
set -euo pipefail

sha="${1:?commit kimliği gerekli}"
day="$(TZ=Europe/Istanbul date +%Y.%m.%d)"
last="$(gh api "repos/$REPO/git/matching-refs/tags/v$day-" --jq '[.[].ref | capture("-(?<n>[0-9]+)$").n | tonumber] | max // 0')"
tag="v$day-$((last + 1))"

gh release create "$tag" --repo "$REPO" --target "$sha" --title "$tag" --generate-notes
echo "Etiket: $tag → $sha"
echo "tag=$tag" >>"${GITHUB_OUTPUT:-/dev/null}"
