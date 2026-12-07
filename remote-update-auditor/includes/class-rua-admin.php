<?php
if (!defined('ABSPATH')) { exit; }

final class RUA_Admin {
    const SLUG = 'remote-update-auditor';
    private static $screen = '';
    const STATUS = array('mismatch'=>'Divergência API/painel','update'=>'Atualização visível','current'=>'Sem atualização oficial','native'=>'Só no painel','external'=>'Fonte externa','unknown'=>'Não identificado','error'=>'Consulta inconclusiva');
    public static function init() {
        if (!is_admin()) { return; }
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('network_admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_rua_scan', array(__CLASS__, 'scan'));
        add_action('admin_post_rua_export', array(__CLASS__, 'export'));
        add_action('admin_post_rua_delete', array(__CLASS__, 'delete'));
    }
    private static function cap() { return is_multisite() ? 'manage_network_options' : 'manage_options'; }
    private static function allowed() { return current_user_can(self::cap()) && (!is_multisite() || is_super_admin()); }
    private static function page_url() { return is_multisite() ? network_admin_url('settings.php?page=' . self::SLUG) : admin_url('tools.php?page=' . self::SLUG); }
    public static function menu() {
        if (!self::allowed()) { return; }
        if (is_multisite()) {
            if (!is_network_admin()) { return; }
            self::$screen = add_submenu_page('settings.php', 'Remote Update Auditor', 'Auditoria de atualizações', self::cap(), self::SLUG, array(__CLASS__, 'render'));
        } else {
            self::$screen = add_management_page('Remote Update Auditor', 'Auditoria de atualizações', self::cap(), self::SLUG, array(__CLASS__, 'render'));
        }
    }
    public static function assets($hook) {
        if (!self::$screen || $hook !== self::$screen || !self::allowed()) { return; }
        $base = plugin_dir_url(dirname(__DIR__) . '/remote-update-auditor.php');
        wp_enqueue_style('rua-audit', $base . 'assets/admin.css', array(), RUA_Audit::VERSION);
        wp_enqueue_script('rua-audit', $base . 'assets/admin.js', array(), RUA_Audit::VERSION, true);
    }
    private static function guard($action) {
        if (!self::allowed()) { wp_die('Acesso restrito à administração.', '', array('response' => 403)); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', '', array('response' => 405)); }
        check_admin_referer($action);
    }
    private static function redirect($notice) {
        wp_safe_redirect(add_query_arg('rua_notice', $notice, self::page_url())); exit;
    }
    public static function scan() {
        self::guard('rua_scan');
        try {
            $report = class_exists('RUA_Operations') ? RUA_Operations::execute('manual',false) : RUA_Audit::run();
            $saved = class_exists('RUA_Operations') || RUA_Audit::save($report);
            if (!$saved && RUA_Audit::load() !== $report) { self::redirect('error'); }
        } catch (Throwable $e) { self::redirect('error'); }
        self::redirect('scanned');
    }
    public static function delete() {
        self::guard('rua_delete');
        RUA_Audit::delete();
        self::redirect(RUA_Audit::load() ? 'error' : 'deleted');
    }
    public static function export() {
        self::guard('rua_export');
        $r = RUA_Audit::load();
        if (!$r) { wp_die('Nenhum relatório disponível.', '', array('response'=>404)); }
        $json = wp_json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) { wp_die('Não foi possível gerar o relatório.', '', array('response'=>500)); }
        nocache_headers();
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="remote-update-audit-' . gmdate('Ymd-His', (int) $r['time']) . '.json"');
        echo $json; // JSON download, not embedded in HTML.
        exit;
    }
    private static function form($action, $label, $class = 'button', $extra = '') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="rua-form ' . esc_attr($extra) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
        wp_nonce_field($action);
        echo '<button type="submit" class="' . esc_attr($class) . '">' . esc_html($label) . '</button></form>';
    }
    private static function date($stamp) { return $stamp > 0 ? wp_date('d/m/Y H:i:s', $stamp) : 'Não registrado'; }
    private static function cell($v) { echo '<td>' . esc_html((string) $v) . '</td>'; }
    private static function yes($b) { return $b ? 'Sim' : 'Não'; }
    private static function metric($label, $num, $class = '') { echo '<div class="rua-metric ' . esc_attr($class) . '"><strong>' . esc_html((string) $num) . '</strong><span>' . esc_html($label) . '</span></div>'; }
    public static function render() {
        if (!self::allowed()) { wp_die('Acesso restrito.', '', array('response'=>403)); }
        $report = RUA_Audit::load();
        echo '<div class="wrap rua-wrap"><div class="rua-heading"><div><p class="rua-eyebrow">REMOTE TECH / DIAGNÓSTICO WORDPRESS</p><h1>Remote Update Auditor <span>v' . esc_html(RUA_Audit::VERSION) . '</span></h1><p>Descubra atualizações que podem não estar chegando ao painel administrativo.</p></div><span class="rua-readonly">Auditoria sem instalação de updates</span></div>';
        $notice = isset($_GET['rua_notice']) && is_string($_GET['rua_notice']) ? sanitize_key(wp_unslash($_GET['rua_notice'])) : '';
        $messages = array('scanned'=>array('success','Auditoria concluída. Consulte o relatório abaixo.'),'deleted'=>array('success','Relatório excluído.'),'error'=>array('error','Não foi possível concluir ou salvar a operação. Se houver um relatório anterior, ele permanece exibido. Verifique o log PHP do servidor.'));
        if (isset($messages[$notice])) { echo '<div class="notice notice-' . esc_attr($messages[$notice][0]) . ' is-dismissible"><p>' . esc_html($messages[$notice][1]) . '</p></div>'; }
        echo '<section class="rua-card"><h2>Verificação manual</h2><p>Consulta HTTPS aos dois endpoints de atualização do WordPress.org, sem reutilizar o resultado do cache nativo. Com cURL PHP, ignora os filtros HTTP do WordPress, mas respeita a política explícita de acesso externo e a configuração de proxy. Sem cURL ou com proxy WordPress, usa o transporte HTTP nativo e sinaliza a limitação.</p><p>Ao iniciar, serão enviados ao WordPress.org identificadores, versões e cabeçalhos públicos dos componentes elegíveis, idioma e versão do WordPress. Componentes com Update URI externo são excluídos da consulta. Não são enviados dados de usuários, senhas, chaves de licença ou endereço do site intencionalmente.</p><div class="rua-actions">';
        self::form('rua_scan','Executar nova auditoria','button button-primary','rua-scan');
        if (class_exists('RUA_Operations')) { echo '<a class="button" href="' . esc_url(RUA_Operations::url()) . '">Operações, histórico e integridade</a>'; }
        if ($report) { self::form('rua_export','Exportar JSON'); self::form('rua_delete','Excluir relatório','button','rua-delete'); }
        $core = is_multisite() ? network_admin_url('update-core.php?force-check=1') : admin_url('update-core.php?force-check=1');
        echo '<a class="button" href="' . esc_url($core) . '">Verificar novamente pelo WordPress</a></div><p class="description">O botão nativo abre a tela oficial e solicita a renovação do cache pelo WordPress. Execute outra auditoria depois para comparar. O relatório independente não altera transientes nem desativa filtros.</p><p class="rua-progress" hidden role="status">Consultando as APIs e comparando as camadas. A página retornará com o relatório.</p></section>';
        if (!$report) { echo '<section class="rua-card"><h2>Nenhuma auditoria registrada</h2><p>Inicie a verificação para analisar plugins ativos e inativos, temas instalados, cache, callbacks, cron e permissões. A ausência de uma atualização no painel não comprova que o componente está atualizado.</p></section></div>'; return; }
        echo '<p class="rua-stamp"><strong>Última auditoria:</strong> ' . esc_html(self::date((int) $report['time'])) . ' · ' . esc_html((string) $report['duration']) . ' s. Fotografia do estado no momento da execução. Consulte Operações para histórico e agendamento.</p>';
        if (($report['context'] ?? '') === 'cron') { echo '<p class="description">Auditoria programada: permissões e contadores administrativos não representam uma sessão autenticada.</p>'; }
        $stats = array('total'=>0,'public'=>0,'visible'=>0,'mismatch'=>0,'raw_diff'=>0,'unknown'=>0);
        foreach ($report['types'] as $group) { foreach ($group['rows'] as $row) {
            $stats['total']++;
            if ($row['official_update']) { $stats['public']++; }
            if ($row['visible_present']) { $stats['visible']++; }
            if ($row['status'] === 'mismatch') { $stats['mismatch']++; }
            if ($row['raw_diff']) { $stats['raw_diff']++; }
            if (in_array($row['status'], array('external','unknown','error','native'), true)) { $stats['unknown']++; }
        } }
        echo '<div class="rua-metrics">'; self::metric('Componentes', $stats['total']); self::metric('Updates WordPress.org', $stats['public']); self::metric('Registros no painel¹', $stats['visible']); self::metric('Divergências API/painel', $stats['mismatch'], $stats['mismatch'] ? 'rua-warn' : ''); self::metric('Diferenças cache/leitura', $stats['raw_diff'], $stats['raw_diff'] ? 'rua-warn' : ''); self::metric('Sem confirmação pública²', $stats['unknown']); echo '</div><p class="description">¹ Entradas do transiente visível, inclusive inválidas; não garante permissão ou renderização real da página. ² Inclui fontes externas, não identificadas, falhas e updates exclusivos do painel. Categorias podem se sobrepor.</p>';
        echo '<section class="rua-card"><h2>Conectividade e transientes</h2><div class="rua-two">';
        foreach ($report['types'] as $type => $group) {
            $api = $group['api']; $raw = $group['raw']; $visible = $group['visible'];
            echo '<div class="rua-api"><h3>' . esc_html($type === 'plugins' ? 'Plugins' : 'Temas') . ' <span class="rua-tag ' . ($api['ok'] ? 'rua-current' : 'rua-error') . '">' . esc_html($api['ok'] ? 'API respondeu' : 'Sem confirmação') . '</span></h3><dl>';
            $fields = array('Endpoint'=>RUA_Audit::ENDPOINTS[$type], 'Transporte'=>$api['transport'], 'Independência dos filtros HTTP'=>self::yes($api['independent']), 'Código HTTP'=>$api['http'] ?: '—', 'Componentes enviados'=>$group['sent'], 'Diagnóstico'=>$api['message'], 'Origem do cache bruto'=>$raw['source'], 'Cache bruto presente'=>self::yes($raw['present']), 'Última verificação bruta'=>self::date($raw['last_checked']), 'Leitura normal presente'=>self::yes($visible['present']), 'Última verificação visível'=>self::date($visible['last_checked']), 'Contador esperado (com permissões)'=>$group['ui_count']['expected'], 'Contador informado pelo WordPress'=>$group['ui_count']['reported'] ?? 'Indisponível', 'Divergência de contador'=>$group['ui_count']['reported'] === null ? 'Não avaliada' : self::yes($group['ui_count']['diff']));
            foreach ($fields as $name=>$value) { echo '<dt>' . esc_html($name) . '</dt><dd>' . esc_html((string) $value) . '</dd>'; }
            echo '</dl></div>';
        }
        echo '</div><p class="description">Horários do cache são registrados pelo próprio WordPress e podem ser alterados por filtros; não comprovam que houve resposta bem-sucedida. Divergências no contador podem indicar filtros de interface ou mudanças entre leituras.</p></section>';
        self::inventory_table($report);
        self::env_table($report['environment']);
        self::hooks_table($report['hooks']);
        echo '<section class="rua-card"><h2>Como interpretar</h2><ol><li>Se a API indicar uma versão superior não exibida, confirme a origem do componente e compare as datas do cache. Uma divergência pode ser apenas cache antigo.</li><li>Se o cache bruto contém uma versão superior que a leitura normal omite, investigue primeiro os callbacks de <code>pre_site_transient_update_*</code> e <code>site_transient_update_*</code>, além do cache de objetos.</li><li>Se o cache bruto também não contém a atualização, confira <code>pre_set_site_transient_update_*</code>, callbacks HTTP, cron e políticas do servidor.</li><li>Se a leitura normal contém a atualização, mas a interface não mostra, compare os contadores esperados e informados, verifique permissões, menus administrativos ou personalizações da interface.</li><li>Para premium, privados e temas filhos, valide com o fornecedor. O WordPress.org pode não conhecer o pacote ou pode haver colisão de identificadores.</li></ol><p><strong>Limite:</strong> hooks listados são evidências de código registrado, não prova de manipulação; não há garantia contra código malicioso no mesmo processo PHP, DNS/TLS/proxy comprometidos ou alterações fora dos hooks inspecionados.</p></section></div>';
    }
    private static function inventory_table($report) {
        echo '<section class="rua-card"><h2>Inventário e comparação por componente</h2><p>As versões das colunas bruto e painel são as registradas como atualização, não necessariamente versões válidas ou instaláveis. A linha Verificada indica a versão instalada que o cache declara ter consultado. Um traço indica ausência de versão registrada.</p><div class="rua-filters"><label for="rua-search">Pesquisar</label><input id="rua-search" type="search" placeholder="Nome, arquivo ou versão"><label for="rua-filter">Filtrar</label><select id="rua-filter"><option value="all">Todos</option><option value="attention">Divergências (qualquer camada)</option>';
        foreach (self::STATUS as $key=>$name) { echo '<option value="' . esc_attr($key) . '">' . esc_html($name) . '</option>'; }
        echo '</select><span id="rua-filter-count" aria-live="polite"></span></div>';
        foreach ($report['types'] as $type=>$group) {
            echo '<h3>' . esc_html($type === 'plugins' ? 'Plugins instalados' : 'Temas instalados') . ' (' . esc_html((string) count($group['rows'])) . ')</h3><div class="rua-scroll"><table class="widefat striped rua-inventory"><thead><tr><th scope="col">Componente</th><th scope="col">Instalada</th><th scope="col">API oficial</th><th scope="col">Cache bruto</th><th scope="col">Painel (transiente)</th><th scope="col">Diagnóstico</th></tr></thead><tbody>';
            foreach ($group['rows'] as $row) {
                $status = $row['status']; $attention = $status === 'mismatch' || $row['raw_diff'];
                echo '<tr data-rua-status="' . esc_attr($status) . '" data-rua-attention="' . ($attention ? '1' : '0') . '"><td><strong>' . esc_html($row['name']) . '</strong><br><code>' . esc_html($row['id']) . '</code><br><small>' . esc_html(($row['active'] ? 'Ativo' : 'Inativo') . ($row['host'] ? ' · ' . $row['host'] : '')) . '</small></td>';
                self::cell($row['installed'] ?: '—'); self::cell($row['official'] ?: '—');
                echo '<td>' . esc_html($row['raw'] ?: '—') . '<br><small>Verificada: ' . esc_html($row['raw_checked'] ?: '—') . '</small></td>';
                echo '<td>' . esc_html($row['visible'] ?: '—') . '<br><small>Verificada: ' . esc_html($row['visible_checked'] ?: '—') . '</small></td>';
                echo '<td><span class="rua-tag rua-' . esc_attr($status) . '">' . esc_html(self::STATUS[$status] ?? 'Indefinido') . '</span>';
                if ($row['raw_diff']) { echo ' <span class="rua-tag rua-mismatch">Cache ≠ leitura</span>'; }
                echo '<p class="rua-reason">' . esc_html($row['reason']) . '</p></td></tr>';
            }
            if (!$group['rows']) { echo '<tr><td colspan="6">Nenhum componente encontrado.</td></tr>'; }
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }
    private static function env_table($e) {
        echo '<section class="rua-card"><h2>Ambiente, políticas e agendamento</h2><div class="rua-two"><div><h3>Ambiente</h3><table class="widefat striped"><tbody>';
        $env = array('WordPress'=>$e['wp'],'PHP'=>$e['php'],'Multisite'=>self::yes($e['multisite']),'Cache de objetos externo'=>self::yes($e['object_cache']),'cURL PHP disponível'=>self::yes($e['curl']),'Proxy WordPress configurado'=>self::yes($e['wp_proxy']),'Permissão update_plugins'=>self::yes($e['capabilities']['update_plugins']),'Permissão update_themes'=>self::yes($e['capabilities']['update_themes']));
        foreach ($env as $key=>$value) { echo '<tr><th scope="row">' . esc_html($key) . '</th>'; self::cell($value); echo '</tr>'; }
        echo '</tbody></table><h3>Próxima execução do WP-Cron</h3><table class="widefat striped"><tbody>';
        foreach ($e['cron'] as $hook=>$stamp) { echo '<tr><th scope="row"><code>' . esc_html($hook) . '</code></th>'; self::cell($stamp ? self::date($stamp) . ($stamp < time() ? ' (horário vencido)' : '') : 'Não agendado'); echo '</tr>'; }
        echo '</tbody></table><p class="description">Cron externo pode ser usado mesmo quando DISABLE_WP_CRON é true. Horário vencido ou ausente merece investigação, não é diagnóstico definitivo.</p></div><div><h3>Constantes</h3><table class="widefat striped"><tbody>';
        foreach ($e['constants'] as $key=>$value) { echo '<tr><th scope="row"><code>' . esc_html($key) . '</code></th>'; self::cell($value); echo '</tr>'; }
        echo '</tbody></table><p class="description">Restrições de atualização automática ou de alteração de arquivos não significam necessariamente ocultação de versões.</p></div></div><div class="rua-two">';
        foreach (array('mu_plugins'=>'MU-plugins (obrigatórios)','dropins'=>'Drop-ins (cache, banco e outros)') as $key=>$label) {
            echo '<div><h3>' . esc_html($label) . '</h3><table class="widefat striped"><tbody>';
            foreach ($e[$key] as $row) { echo '<tr>'; self::cell($row['name']); self::cell($row['id']); echo '</tr>'; }
            if (!$e[$key]) { echo '<tr><td>Nenhum encontrado.</td></tr>'; }
            echo '</tbody></table></div>';
        }
        echo '</div></section>';
    }
    private static function hooks_table($hooks) {
        echo '<section class="rua-card"><h2>Hooks e origem dos callbacks (' . esc_html((string) $hooks['total']) . ')</h2><p>Lista de funções registradas no contexto desta auditoria. Muitos são legítimos, inclusive atualizadores de plugins premium. A presença de um callback não demonstra que ele está ocultando atualizações. Caminhos são relativos ao WordPress quando identificáveis; nenhum código-fonte é lido ou exportado.</p>';
        if ($hooks['total'] > count($hooks['rows'])) { echo '<p>Exibindo os primeiros 500 callbacks por limite de segurança do relatório.</p>'; }
        echo '<details open><summary>Inspecionar callbacks, prioridades e origem</summary><div class="rua-scroll"><table class="widefat striped"><thead><tr><th scope="col">Hook</th><th scope="col">Prioridade</th><th scope="col">Callback</th><th scope="col">Origem</th><th scope="col">Arquivo / linha</th></tr></thead><tbody>';
        foreach ($hooks['rows'] as $row) { echo '<tr>'; self::cell($row['hook']); self::cell($row['priority']); self::cell($row['callback']); self::cell($row['origin']); self::cell($row['file'] . ($row['line'] ? ':' . $row['line'] : '')); echo '</tr>'; }
        if (!$hooks['rows']) { echo '<tr><td colspan="5">Nenhum callback encontrado nos hooks monitorados.</td></tr>'; }
        echo '</tbody></table></div></details></section>';
    }
}
