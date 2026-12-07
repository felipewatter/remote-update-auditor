=== Remote Update Auditor ===
Contributors: remotetech
Tags: updates, diagnostics, plugins, themes, security
Requires at least: 6.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Auditoria manual e programada de atualizações de plugins e temas, sem instalar atualizações nem modificar o cache nativo.

== Installation ==

1. No WordPress: Plugins > Adicionar novo > Enviar plugin. Envie o ZIP e ative.
2. Acesse Ferramentas > Auditoria de atualizações. Em multisite, use Administração da rede > Configurações > Auditoria de atualizações (superadministrador).
3. Clique em Executar nova auditoria. O inventário inclui componentes ativos e inativos da instalação. No multisite, a indicação de ativo se refere ao site do contexto da execução, incluindo ativação em rede para plugins.
4. Examine divergências e exporte JSON se precisar comparar sites ou compartilhar o diagnóstico de forma restrita.
5. Se desejar, acione a verificação nativa pelo botão que abre a tela de atualização do WordPress, depois execute nova auditoria. O relatório anterior é substituído; exporte-o antes se quiser guardá-lo.

== Diagnóstico ==

* API oficial: consulta HTTPS ao WordPress.org com os contratos de update-check/1.1 usados pelo núcleo; cURL direto quando disponível e sem proxy WordPress configurado. Não lê nem reutiliza a resposta do transiente nativo. Respeita WP_HTTP_BLOCK_EXTERNAL e WP_ACCESSIBLE_HOSTS. Se cURL estiver indisponível ou houver proxy WordPress, usa wp_remote_post e identifica que o resultado pode sofrer filtros. Falhas TLS ou de conectividade são reportadas; não há fallback inseguro para HTTP.
* Cache bruto: leitura direta do banco (ou do cache de objetos externo) antes da leitura normal; sem alteração ou limpeza de cache. O cache de objetos e o banco ainda podem ser afetados por código ou infraestrutura externa.
* Painel: leitura via get_site_transient, a fonte normal do WordPress. Também compara a contagem esperada (considerando permissões) com wp_get_update_data, que alimenta indicadores da interface. Não é uma inspeção visual da página; permissões, menus e outros filtros podem ocultar elementos mesmo com dados presentes. A auditoria é executada após o carregamento normal do WordPress; filtros condicionados a outras páginas ou horários podem não estar registrados.
* Divergência: versão pública superior àquela apresentada pelo transiente nativo. Não é prova de ataque; um cache antigo pode produzir o mesmo resultado.
* Cache diferente da leitura: cache bruto registra uma versão superior que não aparece na leitura normal ou aparece com versão inferior. Investigue filtros de leitura e cache.
* Sem atualização oficial: somente quando a API reconhece o identificador e retorna explicitamente no_update com versão não superior.
* Fonte externa: Update URI fora do diretório oficial ou explicitamente desativado. Não consulta URLs arbitrárias, APIs privadas ou licenças. Uma atualização nativa pode estar registrada.
* Não identificado/consulta inconclusiva: a ausência de correspondência ou erro não significa que está atualizado. Plugins premium sem Update URI, forks, temas filhos, slugs coincidentes e componentes privados precisam de validação com o fornecedor.
* Hooks: inventário de callbacks registrados no contexto da auditoria (não em todos os contextos do WordPress), prioridade, origem, arquivo e linha. Não executa callbacks manualmente, não desativa filtros e não modifica código de terceiros. O WordPress executa seus filtros normais ao ler os transientes. Callbacks podem ser legítimos; presença não é prova de supressão.
* Ambiente: cron, permissões, constantes, MU-plugins e drop-ins. Restrições de auto-update não implicam necessariamente bloqueio de consulta ou ocultação.

== Privacy and security ==

A auditoria manual requer autorização administrativa e nonce. A auditoria programada é desativada por padrão e pode ser habilitada na tela Operações. Envia aos endpoints fixos do WordPress.org identificadores, versões, cabeçalhos públicos de identidade, idiomas e versão WP; não envia intencionalmente URL do site, chaves de licença, credenciais, conteúdo ou dados de usuários. Componentes com Update URI externo não são enviados. Cabeçalhos públicos podem conter URLs de autores e componentes. O endpoint pode observar IP e metadados de rede. Não há telemetria para o desenvolvedor. O WP-Cron é configurado apenas quando o administrador habilita o monitoramento; o agendamento é removido na desativação e desinstalação.

O último relatório, até 30 snapshots (até 500 componentes por snapshot), até 100 resultados de integridade e as configurações são guardados localmente. O painel permite excluir os históricos separadamente. O JSON não inclui URLs de download, pacotes, tokens ou caminhos absolutos intencionalmente. Pode conter inventário, versões e nomes de callbacks; trate-o como informação interna. Remova o relatório pelo painel ou desinstalando o plugin.

O plugin não corrige automaticamente supressões, não instala arquivos e não certifica integridade global do WordPress. Código malicioso no mesmo processo PHP, infraestrutura comprometida, modificações no núcleo ou interferências em outros contextos podem impedir ou adulterar a auditoria. Para investigação avançada use uma segunda fonte externa e ambiente isolado.

== References ==

https://developer.wordpress.org/reference/functions/wp_update_plugins/
https://developer.wordpress.org/reference/functions/wp_update_themes/
https://developer.wordpress.org/reference/functions/get_site_transient/
https://developer.wordpress.org/reference/functions/wp_get_update_data/

== Changelog ==

= 1.1.0 =
* Monitoramento opt-in, histórico, alertas, comparação HTTP, verificação de integridade por versão, catálogo individual, consulta WPScan ao vivo, exportação CSV/PDF e download verificado da release.
* Correções de publicação PowerShell e Node.js 24 no checkout.

= 1.0.0 =
* Auditoria independente de plugins e temas com comparação de três camadas, diagnóstico de hooks e ambiente, exportação JSON e suporte administrativo a multisite.

== Operações (1.1.0) ==

Ferramentas > Auditoria — Operações. Agendamento diário, duas vezes ao dia ou semanal; rodízio opcional de uma verificação de integridade por auditoria. Os limites e referências externas estão no README e SECURITY.md. WPScan exige RUA_WPSCAN_TOKEN no wp-config.php, plano autorizado e consulta manual sem cache nem exportação. O download do auditor valida o SHA-256 declarado pelo GitHub, sem instalação automática.
