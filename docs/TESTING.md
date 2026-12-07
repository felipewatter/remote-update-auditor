# Validação técnica

## Offline

`php tests/test.php`: 53 assertivas simuladas, executadas sem rede. O fixture WP_PROXY_HOST força o transporte WordPress simulado mesmo quando o PHP tem extensão cURL. Os mocks cobrem comparação, erros HTTP/JSON, fonte privada, cache de banco/multisite/objetos, escaping, relatório, capability, método e nonce. Não são testes end-to-end de WordPress; autorização e nonce são simulados, não se testa a criptografia de nonce do core.

Outros checks: `php -l` nos PHPs, `node --check` no JS, builder de ZIP com allowlist, conferência de versões, SHA-256, conteúdo e reconstrução no mesmo ambiente. CI programada para PHP 7.4/8.1/8.2/8.3/8.4. PHP 7.4 está fora do suporte upstream e deve ser substituído em produção por versão suportada.

## Matriz manual obrigatória para validação real (ainda não executada)

Em instalação descartável e autorizada:

| Caso | Resultado esperado |
|---|---|
| WP single site, PHP suportado, cURL e acesso HTTPS | API responde, inventário e versões coerentes |
| WP single site sem cURL ou com proxy configurado | Fallback explícito e ausência de alegação de independência |
| Plugin oficial antigo com update disponível | API confirma versão superior, após validação de identidade |
| Filtro de teste em `site_transient_update_plugins` removendo registro conhecido | Cache bruto superior e `raw_diff` detectável (se registro já existir) |
| Cron/cache antigo ou bloqueio HTTP externo | Divergência ou erro explicitado; sem falso status de atualizado |
| Plugin premium/Update URI externa | Fonte externa sem consulta privada |
| Multisite, administrador de site e superadministrador | Acesso restrito, armazenamento da rede e exclusão |
| Object cache externo | Snapshot usa grupo `site-transient`; cache miss não inventa valor |
| Usuário não administrador, GET e nonce inválido | Operações recusadas |
| Exportação e desinstalação | JSON válido, sem pacote/token intencional, opção própria removida |
| WordPress com proxy e firewall de saída | Respeita política; erros DNS/TLS/HTTP relatados |

Remova quaisquer filtros de teste ao concluir. Não crie ou modifique transientes em produção apenas para simular cenários. Registre versão exata, data e evidências sanitizadas de cada teste real.

## v1.1.0 test gates

The legacy fixture suite remains unchanged. Additional tests cover history disappearance, risk triage, path safety, checksum manifests, modified/missing/extra files, CSV formula injection, PDF xref/pages and explicit credential-free failure paths. PowerShell tests parse the publisher and exercise exact run selection with two IDs for the same commit. CI uses an isolated disposable WordPress 6.8.3/MariaDB installation to exercise the native transients, filters, scheduling and storage with mocked public responses; it does not contact production or require live provider credentials. Live WPScan, theme downloads, GitHub download redirects, all hosting configurations, and independent security review remain separate validation tasks.

CI also runs the publisher regression under Windows PowerShell 5.1 and Linux pwsh. Checkout v6 and upload-artifact v7 are pinned to verified Node.js 24 commit SHAs. Offline operations assertions include alternative official checksums and inconclusive HTTP comparisons. The version-bump release job requires every gate to succeed and does not overwrite an existing release.
