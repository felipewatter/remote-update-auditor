# Runbook — investigação de atualizações divergentes

1. Execute em uma instalação que você administra. Faça backup e mantenha um ambiente de homologação para alterações. Registre horário, WordPress, PHP e ambiente.
2. Execute a auditoria antes de limpar o cache. Exporte o JSON e armazene em local protegido. Não publique o inventário de produção.
3. Verifique o transporte: cURL direto é independente dos filtros HTTP do WP, mas não da infraestrutura. Falha/inconclusivo não significa atualizado.
4. Priorize `mismatch` com `raw_diff=true`: examine hooks de leitura do transiente, cache de objetos e diferenças temporais. Se ambas as leituras estiverem antigas, examine cron, conectividade e hooks de escrita/HTTP.
5. Confirme a identidade do componente, em especial plugins sem Update URI, forks, temas filhos e fontes externas. Compare com o fornecedor autorizado; não instale um pacote apenas por correspondência de slug.
6. Compare as contagens do painel considerando permissões e os filtros `wp_get_update_data`, `all_plugins`, `admin_menu` etc. A presença de callback é uma pista, não uma conclusão de culpa.
7. Se apropriado, use a ação nativa de renovação do cache e execute outra auditoria, preservando o relatório anterior. Em staging, investigue plugins/MU-plugins/drop-ins e controles da hospedagem de maneira controlada. Não desative plugins indiscriminadamente em produção.
8. Se houver suspeita fundamentada de comprometimento, trate a instalação como fonte não confiável: examine backups, logs, versões e integridade a partir de ambiente externo; aplique o procedimento de resposta a incidentes da organização.

### Exemplo fictício

Versão instalada 1.0; API 1.2; cache 1.2; transiente normal sem atualização. O resultado é `mismatch` e `raw_diff=true`. Hipóteses incluem filtro de leitura, cache concorrente ou inconsistência de armazenamento. Compare com uma execução isolada e revise a origem dos callbacks registrados. Não atribua intenção sem evidência adicional.

## v1.1.0 runbook

1. Upgrade using the installable ZIP; execute a fresh manual audit. Existing latest JSON is readable.
2. Open Operações and configure frequency only if scheduled inventory transfer is authorized. Check the next WP-Cron time and external cron configuration; cron is not a real-time scheduler.
3. Run the comparative HTTP probe manually; review high-priority findings and history events before changing any third-party filters.
4. Select components for integrity; unavailable/incomplete is not a pass. Configure optional rotation for periodic monitoring. Compare same installed version and verify package identity.
5. For WPScan configure a licensed API token in wp-config.php (never commit); query explicitly and review the ephemeral candidates.
6. Export CSV/PDF for internal audit. Do not publish site-specific reports. Use separate history deletion and JSON deletion if needed.
7. For auditor updates, consult the GitHub release and use the verified manual ZIP download; install only after backup and staging checks.
