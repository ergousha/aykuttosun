# Araç imajlarının TEK kaynağı. Bu dosya DERLENMEZ; bin/* betikleri ve iş akışları imaj adlarını
# `FROM <imaj> AS <ad>` satırlarından okur (bin/_lib.sh: at_tool_image <ad>). Burada durmalarının nedeni
# Dependabot'un (docker ekosistemi, /docker/araclar) sürümleri ve özetleri haftalık güncelleyebilmesidir
# (TG-CI-06). Her imaj sürüm etiketi + sha256 özetiyle sabitlenir; `latest` kullanılmaz.

# Senaryo testleri (make senaryo). Sürüm package.json'daki "cypress" sürümüyle AYNI olmalıdır.
FROM cypress/included:15.21.2@sha256:ed569d6dd485deec4aed62269687c166c34d0fb78153d90b694d9b044a1a9450 AS cypress

# Gizli bilgi taraması (pre-commit kancası ve security.yml).
FROM zricethezav/gitleaks:v8.30.1@sha256:c00b6bd0aeb3071cbcb79009cb16a60dd9e0a7c60e2be9ab65d25e6bc8abbb7f AS gitleaks

# İş akışı denetimi (make lint-meta).
FROM rhysd/actionlint:1.7.12@sha256:b1934ee5f1c509618f2508e6eb47ee0d3520686341fec936f3b79331f9315667 AS actionlint
FROM ghcr.io/zizmorcore/zizmor:1.33.1@sha256:ecd3ffe6158de1322e05a044ed43749bee12b1dccb7e1a7859bc6ac4b2a1c516 AS zizmor

# security.yml: statik analiz, yapılandırma taraması, dinamik tarama.
FROM semgrep/semgrep:1.186.0@sha256:6e1b04340e60e910fbb4ddbf3c857ab0918f064417ad5ac530014ccb3cf8c8f1 AS semgrep
FROM aquasec/trivy:0.76.2@sha256:8f6bb947dbc528902e11f2f5be52f7b519f6a39d5d148f41166f2040499768fb AS trivy
FROM ghcr.io/zaproxy/zaproxy:2.17.0@sha256:9624669db72f54d86c4b46a7064518bd9bf79d8c61a4c31befa9923489f328af AS zap
