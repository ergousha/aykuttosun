#!/usr/bin/env bash
# Canlı siteye erişim için ulaşılabilir IPv4 kenar adresini doğrular ve /etc/hosts'a sabitler (K-ED-25, K-ED-26).
# Hostinger hcdn bazı paylaşımlı GitHub Actions çalıştırıcı çıkış IP'lerinden gelen TCP SYN paketlerini tüm
# kenarlarda düşürebilir; 4 ardışık aday da erişilemezse çıkış IP'sinin engellendiği hızlıca (~16 sn) saptanır.
# Kullanım:
#   canli-kenar.sh dogrula <site-adresi> <ip-listesi-dosyasi> [hosts-etiketi]
#   canli-kenar.sh sabitle <alan-adi> <ipv4> [hosts-etiketi]
set -euo pipefail

pin_host() {
    local host="$1" ip="$2" marker="$3" tmp_hosts
    if [[ ! "$ip" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        echo "::error::Geçersiz IPv4 adresi: $ip" >&2
        return 1
    fi
    if [[ ! "$host" =~ ^[A-Za-z0-9.-]+$ ]]; then
        echo "::error::Geçersiz alan adı: $host" >&2
        return 1
    fi
    if [[ ! "$marker" =~ ^[a-z0-9-]+$ ]]; then
        echo "::error::Geçersiz hosts etiketi: $marker" >&2
        return 1
    fi
    tmp_hosts="$(mktemp)"
    grep -vE "# ${marker}\$" /etc/hosts > "$tmp_hosts" || true
    printf '%s %s # %s\n' "$ip" "$host" "$marker" >> "$tmp_hosts"
    sudo install -o root -g root -m 0644 "$tmp_hosts" /etc/hosts
    rm -f "$tmp_hosts"
}

cmd="${1:?komut gerekli (dogrula | sabitle)}"
case "$cmd" in
    sabitle)
        host="${2:?alan adı gerekli}"
        ip="${3:?IPv4 adresi gerekli}"
        marker="${4:-nightly-live-edge}"
        pin_host "$host" "$ip" "$marker"
        ;;
    dogrula)
        url="${2:?site adresi gerekli}"
        ip_list="${3:?IP listesi dosyası gerekli}"
        marker="${4:-nightly-live-edge}"

        host="${url#https://}"
        host="${host#http://}"
        host="${host%%/*}"
        host="${host%%:*}"

        candidates=()
        while IFS= read -r ip; do
            [[ "$ip" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]] && candidates+=("$ip")
        done < <(
            {
                getent ahostsv4 "$host" 2>/dev/null | awk 'NR==1 {print $1}' || true
                dig +short +time=3 +tries=1 @1.1.1.1 A "$host" 2>/dev/null | head -n 1 || true
                dig +short +time=3 +tries=1 @8.8.8.8 +subnet=185.15.59.0/24 A "$host" 2>/dev/null | head -n 1 || true
                dig +short +time=3 +tries=1 @9.9.9.9 A "$host" 2>/dev/null | head -n 1 || true
                getent ahostsv4 "$host" 2>/dev/null | awk '{print $1}' || true
                dig +short +time=3 +tries=1 @8.8.8.8 A "$host" 2>/dev/null || true
            } | awk '!seen[$0]++'
        )

        echo "Aday IPv4 adresleri ($host): ${candidates[*]:-(yok)}"
        echo "AAAA kayıtları ($host): $(dig +short +time=3 +tries=1 AAAA "$host" 2>/dev/null | tr '\n' ' ' || true)"

        verified=()
        failed=0
        for ip in "${candidates[@]}"; do
            if code="$(curl -4 -sS --connect-timeout 4 --max-time 8 --resolve "$host:443:$ip" -o /dev/null -w '%{http_code}' "https://$host/")" && [[ "$code" =~ ^[23] ]]; then
                echo "✓ $ip → HTTP $code"
                verified+=("$ip")
                if [ "${#verified[@]}" -ge 2 ]; then
                    break
                fi
            else
                echo "✗ $ip erişilemedi" >&2
                failed=$((failed + 1))
                if [ "${#verified[@]}" -eq 0 ] && [ "$failed" -ge 4 ]; then
                    break
                fi
            fi
        done

        : > "$ip_list"
        if [ "${#verified[@]}" -gt 0 ]; then
            printf '%s\n' "${verified[@]}" > "$ip_list"
            pin_host "$host" "${verified[0]}" "$marker"
            echo "Sabitlenen çözümleme ($host): $(getent ahosts "$host" 2>/dev/null | awk '{print $1}' | awk '!seen[$0]++' | tr '\n' ' ' || true)"
            exit 0
        fi
        exit 1
        ;;
    *)
        echo "::error::Bilinmeyen komut: $cmd (beklenen: dogrula | sabitle)" >&2
        exit 2
        ;;
esac
