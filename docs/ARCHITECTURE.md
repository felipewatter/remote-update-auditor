# Arquitetura e fronteiras de confiança

## Componentes

| Módulo | Responsabilidade |
|---|---|
| `remote-update-auditor.php` | Metadados e bootstrap restrito por ABSPATH |
| `RUA_Audit` | Inventário, snapshots, transporte, parsing, comparação, hooks, ambiente e persistência |
| `RUA_Admin` | Menus, capability/nonce/POST, renderização, exportação e exclusão |
| `assets/` | Interface e interação local, sem CDN |
| `uninstall.php` | Remoção da opção do relatório |

## Sequência

```mermaid
sequenceDiagram
  actor Admin
  participant UI as RUA_Admin
  participant Engine as RUA_Audit
  participant DB as Banco / cache
  participant WP as WordPress normal
  participant API as WordPress.org
  Admin->>UI: POST + nonce
  UI->>UI: capability e método
  UI->>Engine: run()
  Engine->>WP: inventário e callbacks
  Engine->>DB: leitura bruta dos transientes
  Engine->>WP: get_site_transient / wp_get_update_data
  Engine->>API: POST HTTPS fixo
  API-->>Engine: versões públicas
  Engine->>Engine: normalização e comparação
  Engine-->>UI: relatório
  UI->>DB: grava apenas opção do auditor
  UI-->>Admin: painel
```

O uso de cURL direto não representa um ambiente independente de execução. O processo PHP, sistema operacional, DNS, proxies, certificados, banco e cache são limites de confiança. O fallback WP HTTP está sujeito aos hooks; WP_HTTP_BLOCK_EXTERNAL é respeitado. A auditoria ocorre em uma página/contexto administrativo: callbacks condicionais fora desse contexto podem não ser detectados. Não há comparação atômica entre as três fontes; alterações concorrentes podem causar diferenças. O snapshot bruto via object cache não contorna a implementação do próprio cache.

## Relatório

`schema: 1`, `auditor`, `time`, `duration`, `environment`, `hooks`, `types.plugins`, `types.themes`. Cada tipo tem metadados de API, snapshots resumidos (presença/horário/fonte), contagem esperada/reportada e `rows`. As linhas registram versões instaladas, oficiais, brutas e visíveis, indicadores de atualização, estado e razão. URLs de pacotes não são retidas intencionalmente. A persistência é uma opção local ou de rede; cada execução substitui a anterior. A exportação requer permissão e nonce.

## Não objetivos

Remediação, scanner de CVEs, validação criptográfica de pacotes, atestação de integridade do WordPress, coleta centralizada, desativação de filtros, inventário completo de todos os contextos ou comparação de fornecedores premium. O painel não é um monitor contínuo.

## v1.1.0 modules

```mermaid
flowchart TD
 M[Manual admin POST] --> L[Local DB lock]
 C[Opt-in WP-Cron] --> L
 L --> A[Existing RUA Audit]
 A --> H[Bounded snapshots and disappearance events]
 H --> N[Admin notices and CSV/PDF]
 C --> I[Optional one-component integrity rotation]
 M --> Q[Explicit catalog or WPScan query]
 M --> G[GitHub release metadata and verified ZIP download]
 I --> W[Fixed official version reference]
 Q --> E[Ephemeral result]
```

Operations are separated from the base audit. Checks use fixed origins, no arbitrary URLs, no ZIP extraction, no file modifications. WPScan results are ephemeral. The latest audit remains schema 1 for backward compatibility; new optional fields carry context and findings.
