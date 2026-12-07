<div align="center">

# Remote Update Auditor

### Auditoria independente da visibilidade de atualizações no WordPress

[![CI](https://github.com/felipewatter/remote-update-auditor/actions/workflows/ci.yml/badge.svg)](https://github.com/felipewatter/remote-update-auditor/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4.svg)](https://www.php.net/)
[![WordPress](https://img.shields.io/badge/WordPress-6.1%2B-21759B.svg)](https://wordpress.org/)
[![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)
[![Release](https://img.shields.io/github/v/release/felipewatter/remote-update-auditor)](https://github.com/felipewatter/remote-update-auditor/releases)

**Remote Tech · [Felipe Silva](https://github.com/felipewatter) · [English documentation](README.en.md)**

</div>

> Projeto experimental, sem auditoria de segurança independente. Uma divergência não prova invasão, ocultação intencional ou vulnerabilidade. A ferramenta não substitui o processo de gestão de patches e não instala atualizações. A versão 1.0.0 foi exercitada em instalação real com cURL e exportação; novos módulos exigem homologação.

## Novidades da v1.1.0 — Operações de segurança

A tela **Ferramentas → Auditoria — Operações** (em multisite: administração da rede) amplia a auditoria original sem instalar atualizações.

| Recurso | Comportamento e limite |
|---|---|
| Agendamento | Opt-in, diário, duas vezes ao dia ou semanal; WP-Cron depende de tráfego ou agendador externo. |
| Histórico | Até 30 snapshots de 500 componentes, com até 100 achados históricos por auditoria. Detecta desaparecimento de uma atualização sem mudança da versão instalada; retirada pelo fornecedor também é possível. |
| Alertas | Avisos administrativos para divergências de alta prioridade e diferenças de integridade; não envia e-mail. |
| Risco | Prioridade operacional, não CVSS. Divergência independente/cache tem prioridade; hooks de atualização e HTTP são classificados como pontos de revisão, não como maliciosos. |
| HTTP | Comparação explícita do mesmo payload por cURL e HTTP WordPress (quando há cURL independente); diferenças de resposta não identificam automaticamente a causa. |
| Integridade | Plugins: manifestos oficiais da versão instalada; temas: ZIP oficial da versão exata, lido sem extração. Detecta arquivos modificados, faltantes e extras; limites de 5 mil arquivos de referência, 16 MiB por arquivo, 128 MiB de leitura, ZIP de até 32 MiB. Sem referência: inconclusivo. |
| Monitoramento de integridade | Rodízio opcional de um componente reconhecido por auditoria programada; últimos 100 resultados. |
| Consulta individual | Catálogo WordPress.org por slug, sinalizado como candidato de identidade; não substitui validação do fornecedor. |
| Código estático | Janela de 45 linhas a partir de até 20 callbacks relevantes, PHP de até 512 KiB, análise lexical sem executar nem retornar trechos de código. |
| WPScan | Consulta manual de um componente, em tempo real, token definido em wp-config.php, sem cache, histórico ou exportação dos dados do fornecedor. Possíveis vulnerabilidades, não comprovação de explorabilidade. |
| CSV e PDF | Exportação local de inventário, achados, histórico e resultados de integridade; CSV neutraliza fórmulas; PDF paginado sem scripts, com limites explícitos. |
| Próprias releases | Consulta ao GitHub e download manual com digest SHA-256 do asset, tamanho limitado, TLS e redirects restritos. Não instala nem altera arquivos do plugin. |

### Configuração e privacidade

- A periodicidade começa desativada. Habilite apenas se autorizar envio recorrente dos identificadores e versões elegíveis ao WordPress.org.
- WPScan: configure a constante `RUA_WPSCAN_TOKEN` em `wp-config.php` (nunca commite o token). Confira [termos de uso](https://wpscan.com/api/) e [contrato da API](https://wpscan.com/docs/api/v3/); para integrações comerciais, verifique o plano exigido. O plugin não persiste nem exporta dados WPScan, mas outros componentes PHP/proxy podem observar chamadas nativas. Não use em instalação suspeita sem isolamento.
- Verifique a fonte legítima do pacote antes de interpretar um slug ou checksum; MD5, quando única referência publicada, é evidência fraca de integridade, não autenticação. A verificação de temas usa hashes SHA-256 derivados de um ZIP público servido via HTTPS; não é assinatura independente.
- Histórico e resultados permanecem no banco local e são removíveis pelo painel. A desinstalação limpa opções próprias e cron. A exclusão do último JSON e a limpeza de histórico são operações distintas.
- A auditoria cron não representa a sessão de um administrador. O contador de UI é inconclusivo nesse contexto. Para casos reais de ocultação, compare a auditoria manual e a programada.
- O resultado em produção da versão 1.0.0 foi validado por instalação e exportação, com cURL real. A 1.1.0 exige nova homologação dos módulos e dos provedores externos. Não são publicados inventários de sites reais.

## 1. Problema operacional

O painel de atualizações do WordPress não constitui uma fonte independente de evidência. A informação exibida resulta de respostas de serviços externos, transientes, cache de objetos, filtros, permissões e lógica da interface. Um plugin legítimo, um proxy, cache antigo, restrições do servidor ou código comprometido podem alterar o resultado. A ausência de um aviso não prova que um componente esteja atualizado.

O Remote Update Auditor confronta três perspectivas em uma auditoria manual: a resposta pública do WordPress.org, o armazenamento bruto de transientes e a leitura normal desses transientes. A investigação inclui a origem dos callbacks relevantes e a contagem usada pelos indicadores nativos.

## 2. Capacidades

| Controle | Implementação |
|---|---|
| Inventário | Plugins e temas instalados, ativos ou inativos; indicação de fonte pública/externa |
| Consulta independente | Dois endpoints HTTPS fixos do WordPress.org, cURL direto quando disponível e sem proxy WordPress |
| Política de saída | Respeito a WP_HTTP_BLOCK_EXTERNAL/WP_ACCESSIBLE_HOSTS; TLS verificado, sem redirecionamentos, resposta até 4 MiB |
| Transporte alternativo | API HTTP do WordPress identificada como não independente quando necessária |
| Cache bruto | Leitura do banco via consultas parametrizadas ou cache de objetos externo |
| Leitura normal | `get_site_transient()` e comparação com `wp_get_update_data()` |
| Comparação | Versões oficiais, brutas, visíveis, estados inconclusivos e divergências |
| Hooks | Callback, prioridade, origem, caminho relativo/basename e linha; até 500 registros |
| Ambiente | Cron, permissões, constantes, MU-plugins, drop-ins, cache, proxy, multisite |
| Interface | Painel administrativo PT-BR, pesquisa, filtros, exportação JSON e exclusão do relatório |
| Autorização | Capability administrativa, superadministrador em multisite, POST e nonce |
| Distribuição | ZIP instalável, SHA-256, build reproduzível e CI com matriz PHP |

Não há dependências externas de runtime além do WordPress e PHP. cURL é opcional, mas recomendado para independência dos filtros HTTP. O núcleo e a infraestrutura ainda fazem parte da fronteira de confiança.

## 3. Arquitetura

![Diagrama da arquitetura: API pública, cache bruto, leitura normal, comparador e relatório](docs/architecture.svg)

```mermaid
flowchart TD
    A[Administrador autorizado] --> B[Inventário e ambiente]
    B --> C[Cache bruto]
    B --> D[Leitura normal dos transientes]
    B --> E[API WordPress.org]
    C --> F[Comparador de versões]
    D --> F
    E --> F
    B --> G[Hooks e permissões]
    G --> H[Relatório local]
    F --> H
    H --> I[Painel e exportação JSON]
```

A auditoria preserva os transientes nativos; somente o relatório próprio é persistido. A ação separada que abre a tela oficial de atualizações pode fazer o WordPress renovar seu cache. Consulte [arquitetura e modelo de confiança](docs/ARCHITECTURE.md).

## 4. Instalação

Requisitos declarados: WordPress 6.1+, PHP 7.4+ (utilize uma versão PHP suportada em produção). Em multisite, ative para a rede se desejar auditar a instalação de forma centralizada.

1. Abra [Releases](https://github.com/felipewatter/remote-update-auditor/releases) e obtenha o arquivo `remote-update-auditor-1.0.0.zip` e `SHA256SUMS.txt`. Use o ZIP **instalável**, não o arquivo automático “Source code”.
2. Confira o SHA-256; a soma verifica integridade em relação ao manifesto, não é assinatura digital.
3. WordPress → Plugins → Adicionar novo → Enviar plugin → Instalar → Ativar.
4. Acesse Ferramentas → Auditoria de atualizações. Em multisite: Administração da rede → Configurações → Auditoria de atualizações.
5. Clique em **Executar nova auditoria**.

Linux/macOS:

```bash
sha256sum -c SHA256SUMS.txt  # Linux; macOS: shasum -a 256 -c SHA256SUMS.txt
```

PowerShell:

```powershell
Get-FileHash .\remote-update-auditor-1.0.0.zip -Algorithm SHA256
Get-Content .\SHA256SUMS.txt
```

Compare as somas antes de instalar. O plugin define `Update URI: false` para evitar colisões com pacotes homônimos do diretório oficial; não implementa atualizações automáticas pelo GitHub. Instale novas versões manualmente, após revisar as notas.

## 5. Interpretando o diagnóstico

| Estado | Significado | Próxima investigação |
|---|---|---|
| `mismatch` | API pública indica versão superior à leitura normal | Verificar cache, hooks HTTP e de transientes, identidade do pacote |
| `update` | Atualização pública presente na leitura normal | Validar compatibilidade e seguir processo de patches |
| `current` | API reconheceu componente e retornou `no_update` não superior | Não interpretar como ausência de CVEs |
| `native` | Atualização superior no painel sem confirmação pública | Investigar fonte privada, fornecedor ou cache |
| `external` | Update URI externa/desativada | Consultar fornecedor e licença |
| `unknown` | Correspondência não conclusiva | Verificar slug, fork, tema filho ou componente privado |
| `error` | Falha na consulta pública | Investigar DNS, TLS, firewall, proxy e política de saída |

`raw_diff` é um sinal adicional que indica versão superior no cache bruto à leitura normal. O contador nativo pode divergir das entradas do transiente e deve ser interpretado considerando as permissões do operador. O plugin não inspeciona a renderização de todas as telas administrativas.

### Exemplo de triagem (dados fictícios)

| Componente | Instalada | API | Cache bruto | Leitura normal | Resultado |
|---|---:|---:|---:|---:|---|
| example/example.php | 1.0 | 1.2 | 1.2 | — | `mismatch`, `raw_diff=true` |
| sample-theme | 2.0 | 2.1 | 2.1 | 2.1 | `update` |
| private/private.php | 3.0 | — | 3.1 | 3.1 | `external` |

O primeiro caso é compatível com interferência na leitura do cache, mas não comprova autoria ou intenção. Consulte o [runbook de investigação](docs/RUNBOOK.md).

## 6. Segurança e privacidade

- Consultas manuais; nenhuma telemetria para o autor e nenhuma tarefa WP-Cron própria.
- Identificadores, versões, cabeçalhos públicos, idioma e versão WP são enviados ao WordPress.org para os componentes elegíveis. O serviço pode observar IP e metadados de rede; fornecedores podem colocar dados inesperados em seus cabeçalhos.
- Não há envio intencional de credenciais, licença, conteúdo ou usuários; não há consulta direta a APIs privadas.
- Relatório local, último snapshot apenas; não compartilhe JSON de produção publicamente. Pode conter versões, nomes de arquivos e detalhes operacionais.
- Código no mesmo processo PHP, core alterado, banco/cache ou rede comprometidos podem adulterar a evidência. Callbacks condicionais podem não ser visíveis no contexto de auditoria.
- Não detecta CVEs diretamente, não verifica hashes dos plugins, não atribui autoria de ataques e não corrige automaticamente a infraestrutura.

Leia [SECURITY.md](SECURITY.md) para reporte responsável e escopo.

## 7. Desenvolvimento e testes

```bash
git clone https://github.com/felipewatter/remote-update-auditor.git
cd remote-update-auditor
find remote-update-auditor tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/test.php
node --check remote-update-auditor/assets/admin.js
python3 scripts/build_release.py
(cd dist && sha256sum -c SHA256SUMS.txt)
```

A suíte original contém 53 assertivas simuladas, complementadas por 48 assertivas de Operações, testes PowerShell (Linux e Windows) e integração em WordPress descartável com MariaDB. O conjunto original cobre: versões divergentes, cache, fontes privadas, respostas inválidas, limites, autorização, método HTTP, nonce, escaping, persistência e exclusão. Os testes offline não dependem de WordPress, banco ou rede reais. O fixture força transporte HTTP simulado mesmo se cURL estiver instalado. Confira [plano de testes e validação manual](docs/TESTING.md).

## 8. CI/CD e releases

O workflow executa lint PHP e testes offline em PHP 7.4, 8.1, 8.2, 8.3 e 8.4, sintaxe JavaScript e duas construções do ZIP para comparar bytes. PRs e pushes em `main` não publicam releases. Tags `vX.Y.Z` liberam o job de publicação somente após aprovação dos jobs anteriores e validação das versões internas. A release recebe o ZIP instalável e SHA-256. O build usa allowlist explícita; testes, scripts e configuração CI não entram no ZIP.

A reprodutibilidade é verificada no mesmo ambiente de build; versões diferentes de Python/zlib podem gerar bytes comprimidos diferentes. O workflow utiliza dependências de Actions e não constitui atestação de proveniência.

## 9. Estrutura

```text
remote-update-auditor/   # diretório instalável do plugin
  assets/               # CSS/JS locais
  includes/             # motor e administração
  readme.txt
  uninstall.php
  remote-update-auditor.php
tests/                  # fixtures offline
scripts/                # build determinístico, script de publicação
docs/                   # arquitetura, investigação, testes, release
.github/                # CI, Dependabot, templates
README.md / README.en.md
SECURITY.md / CONTRIBUTING.md / CHANGELOG.md / LICENSE
```

## 10. Referências técnicas

- [WordPress: wp_update_plugins](https://developer.wordpress.org/reference/functions/wp_update_plugins/)
- [WordPress: wp_update_themes](https://developer.wordpress.org/reference/functions/wp_update_themes/)
- [WordPress: get_site_transient](https://developer.wordpress.org/reference/functions/get_site_transient/)
- [WordPress: wp_get_update_data](https://developer.wordpress.org/reference/functions/wp_get_update_data/)
- [WordPress: nonces](https://developer.wordpress.org/apis/security/nonces/)
- [WordPress: escaping](https://developer.wordpress.org/apis/security/escaping/)

Projeto de código aberto mantido por **Felipe Silva / Remote Tech**. Licença [GPL-2.0-or-later](LICENSE), conforme o cabeçalho do plugin. Contribuições: [CONTRIBUTING.md](CONTRIBUTING.md).
