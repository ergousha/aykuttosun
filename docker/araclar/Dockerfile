# Araç imajlarının TEK kaynağı. Bu dosya DERLENMEZ; bin/* betikleri ve iş akışları imaj adlarını
# `FROM <imaj> AS <ad>` satırlarından okur (bin/_lib.sh: at_tool_image <ad>). Burada durmalarının nedeni
# Dependabot'un (docker ekosistemi, /docker/araclar) sürümleri ve özetleri haftalık güncelleyebilmesidir
# (TG-CI-06). Her imaj sürüm etiketi + sha256 özetiyle sabitlenir; `latest` kullanılmaz.

# Senaryo testleri (make senaryo). Sürüm package.json'daki "cypress" sürümüyle AYNI olmalıdır.
FROM cypress/included:16.7.0@sha256:83cbe9429f642537260ecb496867f344103402dc6991fac4bccfe1a3abdf24bf AS cypress

# Gizli bilgi taraması (pre-commit kancası ve security.yml).
FROM zricethezav/gitleaks:v8.30.1@sha256:c00b6bd0aeb3071cbcb79009cb16a60dd9e0a7c60e2be9ab65d25e6bc8abbb7f AS gitleaks

# İş akışı denetimi (make lint-meta).
FROM rhysd/actionlint:1.7.12@sha256:b1934ee5f1c509618f2508e6eb47ee0d3520686341fec936f3b79331f9315667 AS actionlint
FROM ghcr.io/zizmorcore/zizmor:1.34.0@sha256:7f345fd799c6c70a228d2e32e36cd5cf679fd622bc4431bc9cd8a8c02cda27c3 AS zizmor

# security.yml: statik analiz, yapılandırma taraması, dinamik tarama.
FROM semgrep/semgrep:1.189.0@sha256:2408c330d17e5454690bb878ecbe48161ca20dca131c763128f0dc4b01e27d40 AS semgrep
FROM aquasec/trivy:0.77.0@sha256:6c905f47039ccead7e05e9c452b9a880e02d5a410d7eb6b70fa71fd9f7f54a36 AS trivy
FROM ghcr.io/zaproxy/zaproxy:2.17.1@sha256:fe2488fefce791fb4cb8588a19b0a3b055f50c66fb6fb729e0f91e3a2c9d88d8 AS zap
