#!/usr/bin/env bash
# deploy.yml (TG §10.3): paketi production dalına TEK commit olarak yazar.
#   - Yazma yalnızca deploy anahtarıyla (SSH) yapılır; dal kuralları (rulesets) yalnızca deploy anahtarına izin
#     verir (TG-GIT-08). GITHUB_TOKEN bu dallara yazamaz.
#   - Yeni commit'in atası dalın mevcut ucudur: geçmiş doğrusaldır, force push yoktur; Hostinger `git pull`
#     ile hızlı ileri alır.
#   - Ağaç dalın ucuyla aynıysa (aynı paket) hiçbir şey yazılmaz (yeniden çalıştırmada idempotent).
# Ortam: DEPLOY_KEY (özel anahtar), REPO (sahip/ad), RUN_URL (iş akışı çalıştırması adresi),
# GH_TOKEN (isteğe bağlı; api.github.com/meta hız sınırını aşmamak için);
# REMOTE_URL yalnızca yerel deneme içindir (varsayılan git@github.com:$REPO.git).
# Kullanım: paketi-yayimla.sh <paket-dizini> <dal> <kaynak-sha>
set -euo pipefail

package="${1:?paket dizini gerekli}"
branch="${2:?dal gerekli}"
sha="${3:?kaynak commit kimliği gerekli}"

if [[ ! "$sha" =~ ^[0-9a-f]{40}$ ]]; then
    echo "::error::Geçersiz kaynak commit kimliği (40 karakterlik hex bekleniyor): $sha"
    exit 1
fi

case "$branch" in
    production) ;;
    *) echo "::error::Yalnızca production dalına yazılır: $branch"; exit 1 ;;
esac

if [ -z "${DEPLOY_KEY:-}" ]; then
    echo "::error::DEPLOY_KEY tanımlı değil (ortam gizli bilgisi; docs/github-kurulum.md)."
    exit 1
fi

work="$(mktemp -d)"
cleanup() {
    if [ -f "$work/deploy_key" ]; then
        rm -P "$work/deploy_key" 2>/dev/null || rm -f "$work/deploy_key"
    fi
    rm -rf -- "$work"
}
trap cleanup EXIT

umask 077
printf '%s\n' "$DEPLOY_KEY" >"$work/deploy_key"
curl_args=(-fsS --retry 3 --retry-delay 2 -H "Accept: application/vnd.github+json" -H "X-GitHub-Api-Version: 2022-11-28")
if [ -n "${GH_TOKEN:-}" ]; then
    curl_args+=(-H "Authorization: Bearer $GH_TOKEN")
fi
curl "${curl_args[@]}" https://api.github.com/meta | jq -r '.ssh_keys[] | "github.com " + .' >"$work/known_hosts"
export GIT_SSH_COMMAND="ssh -i $work/deploy_key -o IdentitiesOnly=yes -o UserKnownHostsFile=$work/known_hosts -o StrictHostKeyChecking=yes"
export GIT_AUTHOR_NAME="deploy.yml" GIT_AUTHOR_EMAIL="41898282+github-actions[bot]@users.noreply.github.com"
export GIT_COMMITTER_NAME="$GIT_AUTHOR_NAME" GIT_COMMITTER_EMAIL="$GIT_AUTHOR_EMAIL"

git_dir="$work/repo.git"
git init -q --bare "$git_dir"
git --git-dir="$git_dir" remote add origin "${REMOTE_URL:-git@github.com:$REPO.git}"

parent=""
if git --git-dir="$git_dir" ls-remote --exit-code --heads origin "$branch" >/dev/null; then
    git --git-dir="$git_dir" fetch -q --depth=1 origin "refs/heads/$branch:refs/remotes/origin/$branch"
    parent="$(git --git-dir="$git_dir" rev-parse "refs/remotes/origin/$branch")"
fi

export GIT_INDEX_FILE="$work/index"
git --git-dir="$git_dir" --work-tree="$package" add -A -f .
tree="$(git --git-dir="$git_dir" write-tree)"

if [ -n "$parent" ] && [ "$(git --git-dir="$git_dir" rev-parse "$parent^{tree}")" = "$tree" ]; then
    echo "$branch zaten bu paketi içeriyor ($parent); yazılacak bir şey yok."
    echo "published=false" >>"${GITHUB_OUTPUT:-/dev/null}"
    exit 0
fi

message="deploy: $sha

Kaynak: https://github.com/$REPO/commit/$sha
İş akışı: ${RUN_URL:-}"

commit="$(git --git-dir="$git_dir" commit-tree "$tree" ${parent:+-p "$parent"} -m "$message")"
git --git-dir="$git_dir" push -q origin "$commit:refs/heads/$branch"
echo "$branch ← $commit (kaynak $sha, ağaç $tree)"
echo "published=true" >>"${GITHUB_OUTPUT:-/dev/null}"
