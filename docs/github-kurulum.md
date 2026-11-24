# GitHub kurulumu (dal kuralları, ortamlar, deploy anahtarı, güvenlik ayarları)

Bu dosyadaki ayarlar depoda **hazır** durur ama GitHub'a **uygulanmamıştır**: uygulamak depo sahibinin onayını
gerektirir ([uygulama planı §9](uygulama-plani.md)). Komutlar `gh` (GitHub CLI) ile, depo yöneticisi yetkisine
sahip bir hesapla, depo kökünden çalıştırılır. Her bölüm ayrı uygulanabilir; sıra önerilen sıradır.

```sh
REPO=ergousha/aykuttosun          # gh repo view --json nameWithOwner --jq .nameWithOwner
gh auth status                    # yönetici yetkili hesapla oturum açık olmalı
```

> Ruleset'ler `main` dalında **yalnızca PR ile** değişiklik kabul eder ve zorunlu denetimler (ci.yml,
> security.yml) yeşil olmadan merge'e izin vermez. Uygulamadan önce `feat/yeni-yapi` dalının `main`'e
> birleştirilmiş ve iş akışlarının en az bir kez çalışmış olması önerilir; aksi hâlde ilk PR'da denetimler
> "bekleniyor" görünür.

## 1. Depo ayarları: yalnızca squash merge (TG-GIT-04, TG-GIT-05)

PR başlığı (Conventional Commits) squash commit mesajı olur.

```sh
gh api -X PATCH "repos/$REPO" \
  -F allow_squash_merge=true -F allow_merge_commit=false -F allow_rebase_merge=false \
  -f squash_merge_commit_title=PR_TITLE -f squash_merge_commit_message=PR_BODY \
  -F delete_branch_on_merge=true -F allow_auto_merge=false -F allow_update_branch=true
```

İş akışlarının varsayılan `GITHUB_TOKEN` yetkisi salt okunur olsun; iş akışları PR onaylayamasın (TG-CI-02):

```sh
gh api -X PUT "repos/$REPO/actions/permissions/workflow" \
  -f default_workflow_permissions=read -F can_approve_pull_request_reviews=false
```

İsteğe bağlı ek sertleştirme: yalnızca tam SHA'ya sabitlenmiş Action'lar çalışsın (TG-CI-01 zaten iş akışlarında
uygulanıyor; bu ayar GitHub tarafında da zorlar):

```sh
gh api -X PUT "repos/$REPO/actions/permissions" -F enabled=true -f allowed_actions=all -F sha_pinning_required=true
```

## 2. Güvenlik ayarları (TG-GIT-11, TG-CFG-06)

Depo herkese açık olduğu için secret scanning ücretsizdir. 24-11-2026 itibarıyla secret scanning ve push
protection **açık**, Dependabot güvenlik güncellemeleri **kapalıdır**. Dependabot uyarılarını ve güvenlik
güncellemelerini açmak için:

```sh
gh api -X PUT "repos/$REPO/vulnerability-alerts"          # Dependabot uyarıları
gh api -X PUT "repos/$REPO/automated-security-fixes"      # Dependabot güvenlik güncellemeleri (PR açar)
gh api -X PATCH "repos/$REPO" --input - <<'EOF'
{
  "security_and_analysis": {
    "secret_scanning": { "status": "enabled" },
    "secret_scanning_push_protection": { "status": "enabled" }
  }
}
EOF
```

Haftalık sürüm güncellemeleri `.github/dependabot.yml` ile gelir (TG-CI-06); dosya `main`'e girince kendiliğinden
etkinleşir. `dast` etiketi, PR'da isteğe bağlı OWASP ZAP taramasını açar:

```sh
gh label create dast -R "$REPO" --color B60205 --description "PR'da OWASP ZAP taramasını çalıştır"
```

## 3. Dal kuralları (rulesets, TG-GIT-01..10)

Kurallar `.github/rulesets/*.json` dosyalarındadır (TG-GIT-10):

| Dosya | Hedef | Kural |
|---|---|---|
| `main.json` | `main` | Yalnızca PR; 0 onay (TG-GIT-03); açık inceleme konuşması varken merge yok; yalnızca squash; doğrusal geçmiş; force push ve silme yok; zorunlu denetimler yeşil ve dal güncel (strict); **bypass yok** (yöneticiler dahil, TG-GIT-01, TG-GIT-07) |
| `deploy-dallari-koruma.json` | `staging`, `production` | Silme, force push ve doğrusal olmayan geçmiş yok; **bypass yok** |
| `deploy-dallari-yazma.json` | `staging`, `production` | Dalı oluşturma ve güncelleme yalnızca **deploy anahtarıyla** (bypass: DeployKey). PR merge'ü de bir güncelleme olduğundan bu dallar PR hedefi olamaz (TG-GIT-08) |
| `surum-etiketleri.json` | `v*` etiketleri | Etiket silinemez, taşınamaz (TG-GIT-09) |
| `surum-etiketi-olusturma.json` | `v*` etiketleri | Etiketi yalnızca GitHub Actions (deploy.yml) oluşturur |

Zorunlu denetimler (`main.json`): ci.yml → `lint-php`, `lint-ui`, `lint-meta`, `test-unit`, `test-component`,
`kapsam`, `test-senaryo (masaustu)`, `test-senaryo (mobil)`, `build`; security.yml → `secrets`, `deps`, `sast`,
`codeql`, `config`. (`dast` haftalıktır, zorunlu değildir.) Bir iş adı değişirse `main.json` da güncellenmelidir.

İlk kurulum:

```sh
for f in .github/rulesets/*.json; do
  gh api -X POST "repos/$REPO/rulesets" --input "$f" --jq '"\(.id)  \(.name)"'
done
```

Sonraki güncellemeler (JSON değişince), ad eşleşmesiyle:

```sh
for f in .github/rulesets/*.json; do
  name="$(jq -r .name "$f")"
  id="$(gh api "repos/$REPO/rulesets" --jq ".[] | select(.name == \"$name\") | .id")"
  gh api -X PUT "repos/$REPO/rulesets/$id" --input "$f" --jq '"\(.id)  \(.name)"'
done
```

GitHub'daki hâli depoya geri aktarmak (TG-GIT-10 "dışa aktarılmış JSON"):

```sh
gh api "repos/$REPO/rulesets/<id>" --jq '{name, target, enforcement, conditions, bypass_actors, rules}'
```

**İkinci geliştirici katıldığında** (TG-GIT-03): `main.json`'da `required_approving_review_count` → `1`,
`require_code_owner_review` → `true` yapılır, `.github/CODEOWNERS` güncellenir ve yukarıdaki güncelleme komutu
çalıştırılır.

## 4. Ortamlar: `staging` ve `production` (TG-CI-03)

İki ortam da yalnızca `main` dalından çalışan iş akışlarına açıktır. `production` ortamında onay zorunludur
(deploy.yml üretime terfiden önce bekler). Tek geliştirici kendi deploy'unu onaylayabilsin diye
`prevent_self_review` kapalıdır.

```sh
owner_id="$(gh api user --jq .id)"

gh api -X PUT "repos/$REPO/environments/staging" --input - <<'EOF'
{ "deployment_branch_policy": { "protected_branches": false, "custom_branch_policies": true } }
EOF
gh api -X POST "repos/$REPO/environments/staging/deployment-branch-policies" -f name=main -f type=branch

gh api -X PUT "repos/$REPO/environments/production" --input - <<EOF
{
  "wait_timer": 0,
  "prevent_self_review": false,
  "reviewers": [{ "type": "User", "id": $owner_id }],
  "deployment_branch_policy": { "protected_branches": false, "custom_branch_policies": true }
}
EOF
gh api -X POST "repos/$REPO/environments/production/deployment-branch-policies" -f name=main -f type=branch
```

Ortam değişkenleri ve gizli bilgileri:

| Ad | Tür | Ortam | Değer |
|---|---|---|---|
| `SITE_URL` | değişken | staging | `https://staging.aykuttosun.org` |
| `SITE_URL` | değişken | production | `https://aykuttosun.org` |
| `DEPLOY_KEY` | gizli | staging, production | deploy anahtarının özel kısmı (aşağıda) |
| `TEMEL_KIMLIK` | gizli | staging | hazırlık ortamının parola koruması, `kullanıcı:parola` (TG-ENV-09) |
| `PRODUCTION_URL` | depo değişkeni | — | `https://aykuttosun.org`; **geçişten sonra** tanımlanır, nightly.yml canlı site denetimlerini açar |

```sh
gh variable set SITE_URL -R "$REPO" --env staging --body https://staging.aykuttosun.org
gh variable set SITE_URL -R "$REPO" --env production --body https://aykuttosun.org
gh secret set TEMEL_KIMLIK -R "$REPO" --env staging          # istemde "kullanıcı:parola" girilir
# Geçişten sonra:
gh variable set PRODUCTION_URL -R "$REPO" --body https://aykuttosun.org
```

## 5. Deploy anahtarı (TG-GIT-08, TG §4)

`staging` ve `production` dallarına yalnızca bu anahtar yazar. Özel kısmı yalnızca iki ortamın gizli bilgisidir;
bilgisayarda saklanmaz. GitHub deploy anahtarları depo düzeyindedir; dal kuralları (bölüm 3) deploy
anahtarlarına `staging`/`production` yazma izni verir, `main`'e vermez (main kuralında bypass yoktur).

```sh
dir="$(mktemp -d)"
ssh-keygen -t ed25519 -N '' -C 'deploy.yml staging/production' -f "$dir/deploy_key"
gh repo deploy-key add "$dir/deploy_key.pub" -R "$REPO" --allow-write --title 'deploy.yml (staging/production)'
gh secret set DEPLOY_KEY -R "$REPO" --env staging    < "$dir/deploy_key"
gh secret set DEPLOY_KEY -R "$REPO" --env production < "$dir/deploy_key"
rm -P "$dir/deploy_key" "$dir/deploy_key.pub" 2>/dev/null || rm -f "$dir/deploy_key" "$dir/deploy_key.pub"
```

Hostinger'ın depodan **okuması** için hPanel'in ürettiği ayrı, salt okunur deploy anahtarı eklenir
([gecis.md](gecis.md)); o anahtara yazma izni verilmez.

`staging` ve `production` dalları ilk deploy'da iş akışı tarafından oluşturulur; elle oluşturulmaz.

## 6. Doğrulama

```sh
gh api "repos/$REPO/rulesets" --jq '.[] | "\(.id)  \(.enforcement)  \(.name)"'
git push origin HEAD:main            # reddedilmeli: "Changes must be made through a pull request"
git push origin HEAD:staging         # reddedilmeli: yalnızca deploy anahtarı
gh api "repos/$REPO/environments" --jq '.environments[] | "\(.name)  \(.protection_rules | map(.type) | join(","))"'
gh api "repos/$REPO" --jq '.security_and_analysis'
```

## 7. Gizli bilgi sızıntısı prosedürü (TG-CFG-08)

Bir gizli bilgi commit'e girerse (gitleaks, secret scanning veya push protection uyarısı):

1. Gizli bilgi **hemen** kaynağında değiştirilir (hPanel veritabanı parolası, WhatsApp/Meta anahtarı, SMTP,
   Turnstile, deploy anahtarı: yenisi üretilir, eskisi silinir).
2. Sunucudaki `.env` (public_html'in bir üstünde) yeni değerle güncellenir; GitHub ortam gizli bilgileri
   (`DEPLOY_KEY`, `TEMEL_KIMLIK`) değiştiyse `gh secret set` ile yenilenir.
3. En son Git geçmişi temizlenir (ör. `git filter-repo`), depo sahibinin onayıyla ve geçici olarak ruleset'teki
   force push yasağı kaldırılarak. Yalnızca dosyayı silen bir commit yeterli **değildir**.
4. Gerçek bir gizli bilgi `.gitleaks.toml` izin listesine **eklenmez**.
