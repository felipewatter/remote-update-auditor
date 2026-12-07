<?php
if (!defined('ABSPATH')) { exit; }

/** Bounded, opt-in operational monitoring. Never changes native update state. */
final class RUA_Operations {
    const SETTINGS = 'rua_ops_settings_v1';
    const HISTORY = 'rua_ops_history_v1';
    const INTEGRITY = 'rua_ops_integrity_v1';
    const LOCK = 'rua_ops_lock_v1';
    const CRON = 'rua_scheduled_audit_v1';
    const SLUG = 'remote-update-auditor-operations';
    const MAX_HISTORY = 30;
    const MAX_ROWS = 500;
    const FREQUENCIES = array('off','daily','twicedaily','weekly');

    public static function init() {
        add_action(self::CRON, array(__CLASS__, 'cron'));
        if (!is_admin()) { return; }
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('network_admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_notices', array(__CLASS__, 'notice'));
        add_action('network_admin_notices', array(__CLASS__, 'notice'));
        foreach (array('settings','probe','check','export','clear') as $action) {
            add_action('admin_post_rua_ops_' . $action, array(__CLASS__, $action));
        }
    }
    private static function cap() { return is_multisite() ? 'manage_network_options' : 'manage_options'; }
    public static function allowed() { return current_user_can(self::cap()) && (!is_multisite() || is_super_admin()); }
    public static function url() {
        return is_multisite() ? network_admin_url('settings.php?page=' . self::SLUG) : admin_url('tools.php?page=' . self::SLUG);
    }
    private static function guard($action) {
        if (!self::allowed()) { wp_die('Acesso restrito.', '', array('response'=>403)); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', '', array('response'=>405)); }
        check_admin_referer('rua_ops_' . $action);
    }
    private static function post($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    private static function redirect($notice) {
        wp_safe_redirect(add_query_arg('rua_ops_notice', $notice, self::url())); exit;
    }
    public static function get($key, $default = array()) {
        return is_multisite() ? get_site_option($key,$default) : get_option($key,$default);
    }
    public static function put($key,$value) {
        return is_multisite() ? update_site_option($key,$value) : update_option($key,$value,false);
    }
    public static function remove($key) {
        return is_multisite() ? delete_site_option($key) : delete_option($key);
    }
    public static function configuration() {
        $s = self::get(self::SETTINGS);
        if (!is_array($s)) { $s = array(); }
        $frequency = $s['frequency'] ?? 'off';
        return array('frequency'=>in_array($frequency,self::FREQUENCIES,true) ? $frequency : 'off', 'integrity'=>!empty($s['integrity']));
    }
    public static function history() {
        $h = self::get(self::HISTORY);
        return is_array($h) ? array_slice($h, -self::MAX_HISTORY) : array();
    }
    public static function integrity() {
        $i = self::get(self::INTEGRITY);
        return is_array($i) ? $i : array();
    }
    private static function on_main($fn) {
        $switched = is_multisite() && get_current_blog_id() !== (int) get_main_site_id(get_current_network_id());
        if ($switched) { switch_to_blog((int) get_main_site_id(get_current_network_id())); }
        try { return $fn(); } finally { if ($switched) { restore_current_blog(); } }
    }
    /** Atomic option creation; compare-and-delete avoids releasing another request's lock. */
    private static function unlock($token) {
        global $wpdb;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",self::LOCK,$token));
        wp_cache_delete(self::LOCK,'options');
        wp_cache_delete('notoptions','options');
    }
    private static function locked($fn) {
        $token = time() . ':' . wp_generate_uuid4();
        if (!add_option(self::LOCK,$token,'',false)) {
            $old = get_option(self::LOCK,'');
            if (!is_string($old) || !preg_match('/^(\d+):[a-f0-9-]+$/D',$old,$m) || time() - (int)$m[1] < 300) {
                throw new RuntimeException('busy');
            }
            self::unlock($old);
            if (!add_option(self::LOCK,$token,'',false)) { throw new RuntimeException('busy'); }
        }
        try { return $fn(); } finally { self::unlock($token); }
    }
    public static function reconcile_schedule($frequency) {
        return self::on_main(static function () use ($frequency) {
            $current = wp_get_scheduled_event(self::CRON);
            if ($frequency === 'off') { return wp_clear_scheduled_hook(self::CRON) !== false; }
            if ($current && $current->schedule === $frequency) { return true; }
            if (wp_clear_scheduled_hook(self::CRON) === false) { return false; }
            return wp_schedule_event(time()+60,$frequency,self::CRON) === true;
        });
    }
    public static function deactivate() { self::reconcile_schedule('off'); }
    public static function cron() {
        if (is_multisite() && !is_main_site()) { return; }
        $s = self::configuration();
        if ($s['frequency'] === 'off') { return; }
        try { self::execute('cron',false); } catch (Throwable $e) { /* Previous report retained. Retry on next scheduled run. */ }
    }
    public static function settings() {
        self::guard('settings');
        $frequency = self::post('frequency');
        if (!in_array($frequency,self::FREQUENCIES,true)) { wp_die('Periodicidade inválida.', '', array('response'=>400)); }
        $old = self::configuration();
        $new = array('frequency'=>$frequency,'integrity'=>self::post('integrity')==='1');
        try {
            if (!self::reconcile_schedule($frequency)) { throw new RuntimeException('schedule'); }
            self::put(self::SETTINGS,$new);
            if (self::configuration() !== $new) { throw new RuntimeException('settings'); }
        } catch (Throwable $e) { self::reconcile_schedule($old['frequency']); self::redirect('error'); }
        self::redirect('saved');
    }
    public static function probe() {
        self::guard('probe');
        try { self::execute('manual',true); } catch (Throwable $e) { self::redirect('error'); }
        self::redirect('scanned');
    }
    /** Priority is an investigation signal, not a CVSS score or attribution of malicious behavior. */
    public static function row_risk($r) {
        if (!empty($r['raw_diff'])) { return 'high'; }
        if (($r['status'] ?? '') === 'mismatch') { return !empty($r['independent']) ? 'high' : 'medium'; }
        if (!empty($r['http_diff'])) { return 'medium'; }
        if (in_array($r['status'] ?? '',array('unknown','external','error','native','update'),true)) { return 'medium'; }
        return 'info';
    }
    public static function hook_risk($h) {
        $hook = $h['hook'] ?? '';
        $name = $h['callback'] ?? '';
        if (preg_match('/(?:disable|suppress|hide|block|remove).*(?:update|upgrade)|(?:update|upgrade).*(?:disable|suppress|hide|block|remove)/i',$name)
            && preg_match('/update_(plugins|themes)|auto_update|pre_http_request/',$hook)) { return 'review-high'; }
        if ((strpos($hook,'update_plugins_')===0 || strpos($hook,'update_themes_')===0 || strpos($hook,'site_transient_update_')!==false) && preg_match('/injectupdate|check_for_updates|check_update|updatechecker|addon_manager/i',$name)) { return 'vendor'; }
        if (preg_match('/^(?:pre_site_transient_|site_transient_|pre_set_site_transient_)update_(?:plugins|themes)$/D',$hook)
            || in_array($hook,array('pre_http_request','http_response','http_request_args','wp_get_update_data'),true)) { return 'review'; }
        if (strpos($hook,'update_plugins_')===0 || strpos($hook,'update_themes_')===0) { return 'vendor'; }
        return 'context';
    }
    public static function flatten($report) {
        $rows = array();
        foreach (array('plugins','themes') as $type) {
            $group = $report['types'][$type] ?? array();
            foreach ($group['rows'] ?? array() as $row) {
                if (!is_array($row) || !isset($row['id'])) { continue; }
                $row['type'] = $type;
                $row['independent'] = !empty($group['api']['independent']);
                $row['risk'] = self::row_risk($row);
                $rows[$type.':'.$row['id']] = $row;
            }
        }
        return $rows;
    }
    public static function snapshot($report) {
        $all = self::flatten($report);
        $rows = array();
        foreach (array_slice($all,0,self::MAX_ROWS,true) as $id=>$r) {
            $rows[$id] = array_intersect_key($r,array_flip(array('installed','official','visible','raw','status','official_update','visible_update','raw_diff','http_diff','risk')));
        }
        return array('time'=>(int)($report['time']??time()),'context'=>$report['context']??'manual','truncated'=>count($all)>self::MAX_ROWS,'rows'=>$rows,'findings'=>array_slice($report['findings']??array(),0,100));
    }
    public static function disappeared($previous,$current) {
        $out = array();
        foreach ($previous['rows']??array() as $id=>$old) {
            $new = $current['rows'][$id]??null;
            if (!is_array($new) || empty($old['visible_update']) || !empty($new['visible_update']) || ($old['installed']??null)!==($new['installed']??null)) { continue; }
            $pending = !empty($new['official_update']) || !empty($new['raw_diff']);
            $out[] = array('id'=>$id,'before'=>$old['visible']??'','installed'=>$new['installed']??'','risk'=>$pending?'high':'medium','reason'=>$pending?'Atualização deixou de aparecer sem mudança de versão instalada; outra camada ainda indica versão superior.':'Atualização deixou de aparecer; pode ter sido retirada pelo fornecedor, cache ou fonte inconclusiva.');
        }
        return $out;
    }
    public static function findings($report,$previous=array()) {
        $out = array();
        foreach (self::flatten($report) as $id=>$r) {
            if ($r['risk']==='high' || !empty($r['http_diff']) || ($r['status']??'')==='mismatch') {
                $out[] = array('id'=>$id,'risk'=>$r['risk'],'reason'=>$r['reason']??'Divergência observada.');
            }
        }
        foreach (self::disappeared($previous,self::snapshot($report)) as $row) { $out[]=$row; }
        if (($report['environment']['constants']['AUTOMATIC_UPDATER_DISABLED']??'')==='true') {
            $out[] = array('id'=>'policy:automatic-updater','risk'=>'medium','reason'=>'Atualizações automáticas desativadas; revisar política de patches. Não comprova ocultação.');
        }
        return array_slice($out,0,500);
    }
    public static function execute($context='manual',$probe=false) {
        return self::on_main(static function () use ($context,$probe) {
            return self::locked(static function () use ($context,$probe) {
                $report = RUA_Audit::run($probe,$context);
                $history = self::history();
                $previous = $history ? $history[count($history)-1] : array();
                $report['findings'] = self::findings($report,$previous);
                $report['context'] = $context;
                if (!RUA_Audit::save($report) && RUA_Audit::load() !== $report) { throw new RuntimeException('report'); }
                $history[] = self::snapshot($report);
                $next_history=array_slice($history,-self::MAX_HISTORY);
                if (!self::put(self::HISTORY,$next_history) && self::history()!==$next_history) { throw new RuntimeException('history'); }
                if ($context==='cron' && self::configuration()['integrity']) {
                    try { self::rotate_integrity($report); } catch (Throwable $e) { /* Keep the core report. */ }
                }
                return $report;
            });
        });
    }
    private static function rotate_integrity($report) {
        $eligible = array_filter(self::flatten($report),static function($r){ return !empty($r['official']) && ($r['source']??'')!=='external'; });
        $results = self::integrity();
        uasort($eligible,static function($a,$b) use($results) {
            $ka=$a['type'].':'.$a['id']; $kb=$b['type'].':'.$b['id'];
            return (int)($results[$ka]['time']??0) <=> (int)($results[$kb]['time']??0);
        });
        foreach ($eligible as $id=>$row) { self::save_integrity($id,RUA_Checks::integrity($row)); break; }
    }
    private static function save_integrity($id,$result) {
        $results=self::integrity(); unset($results[$id]); $results[$id]=$result;
        self::put(self::INTEGRITY,array_slice($results,-100,null,true));
    }
    public static function clear() {
        self::guard('clear');
        try { self::on_main(static function(){ return self::locked(static function(){
            self::remove(self::HISTORY); self::remove(self::INTEGRITY); return true;
        }); }); } catch (Throwable $e) { self::redirect('error'); }
        self::redirect('cleared');
    }
    public static function check() {
        self::guard('check');
        $kind=self::post('kind');
        try {
            if ($kind==='github') { self::result_page('GitHub Release',RUA_Checks::github()); return; }
            if ($kind==='github_download') { RUA_Checks::github_download(); return; }
            $id=self::post('component');
            $rows=self::flatten(RUA_Audit::load());
            if (strlen($id)>400 || !isset($rows[$id])) { throw new RuntimeException('component'); }
            $row=$rows[$id];
            list($inventory)=RUA_Audit::inventory();
            if (!isset($inventory[$row['type']][$row['id']]) || $inventory[$row['type']][$row['id']]['installed']!==$row['installed']) { throw new RuntimeException('inventory changed'); }
            if ($kind==='integrity') {
                self::on_main(static function() use($id,$row){ return self::locked(static function() use($id,$row){
                    self::save_integrity($id,RUA_Checks::integrity($row));
                    return true;
                }); });
                self::redirect('integrity');
            }
            if ($kind==='catalog') { self::result_page('Consulta individual WordPress.org',RUA_Checks::catalog($row)); return; }
            if ($kind==='wpscan') { self::result_page('WPScan — consulta em tempo real, sem armazenamento',RUA_Checks::wpscan($row)); return; }
        } catch (Throwable $e) { self::redirect('error'); }
        wp_die('Operação inválida.', '', array('response'=>400));
    }
    private static function result_page($title,$result) {
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="pt-BR"><meta charset="UTF-8"><title>'.esc_html($title).'</title><main style="max-width:1000px;margin:32px auto;padding:16px;font:16px system-ui"><h1>'.esc_html($title).'</h1><p><a href="'.esc_url(self::url()).'">Voltar ao painel</a></p><pre style="white-space:pre-wrap;overflow-wrap:anywhere;background:#f5f5f5;padding:16px">'.esc_html(wp_json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre></main></html>';
        exit;
    }
    public static function export() {
        self::guard('export');
        $r=RUA_Audit::load();
        if (!$r) { wp_die('Sem relatório.', '', array('response'=>404)); }
        $format=self::post('format');
        if (!in_array($format,array('csv','pdf'),true)) { wp_die('Formato inválido.', '', array('response'=>400)); }
        RUA_Reports::download($format,$r,self::history(),self::integrity());
    }
    public static function menu() {
        if (!self::allowed()) { return; }
        if (is_multisite()) {
            if (!is_network_admin()) { return; }
            add_submenu_page('settings.php','Remote Update Auditor — Operações','Auditoria — Operações',self::cap(),self::SLUG,array(__CLASS__,'render'));
        } else { add_management_page('Remote Update Auditor — Operações','Auditoria — Operações',self::cap(),self::SLUG,array(__CLASS__,'render')); }
    }
    public static function notice() {
        if (!self::allowed() || (is_multisite() && !is_network_admin())) { return; }
        $r=RUA_Audit::load();
        $high=array_filter($r['findings']??array(),static function($x){return ($x['risk']??'')==='high';});
        $different=array_filter(self::integrity(),static function($x){return ($x['status']??'')==='different';});
        if (!$high && !$different) { return; }
        echo '<div class="notice notice-warning"><p><strong>Remote Update Auditor:</strong> '.esc_html((string)count($high)).' achados prioritários de atualização e '.esc_html((string)count($different)).' verificações de integridade com diferenças (últimos resultados). Não comprovam invasão. <a href="'.esc_url(self::url()).'">Revisar evidências</a>.</p></div>';
    }
    private static function open_form($action) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:12px 0"><input type="hidden" name="action" value="'.esc_attr('rua_ops_'.$action).'">';
        wp_nonce_field('rua_ops_'.$action);
    }
    private static function button($label,$name='',$value='') {
        echo '<button class="button" type="submit"'.($name?' name="'.esc_attr($name).'" value="'.esc_attr($value).'"':'').'>'.esc_html($label).'</button> ';
    }
    private static function table($headers,$rows) {
        echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr>';
        foreach ($headers as $head) { echo '<th>'.esc_html($head).'</th>'; }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>'; foreach ($row as $cell) { echo '<td style="overflow-wrap:anywhere">'.esc_html((string)$cell).'</td>'; } echo '</tr>';
        }
        if (!$rows) { echo '<tr><td colspan="'.count($headers).'">Sem registros.</td></tr>'; }
        echo '</tbody></table></div>';
    }
    public static function render() {
        if (!self::allowed()) { wp_die('Acesso restrito.', '', array('response'=>403)); }
        $r=RUA_Audit::load(); $s=self::configuration(); $history=self::history(); $integrity=self::integrity(); $rows=self::flatten($r);
        $messages=array('saved'=>'Configuração salva.','scanned'=>'Auditoria comparativa concluída.','integrity'=>'Resultado de integridade registrado.','cleared'=>'Histórico e integridade excluídos.','error'=>'Operação não concluída. Confira permissões, rede, inventário ou auditoria concorrente; não houve instalação de arquivos.');
        $notice=isset($_GET['rua_ops_notice'])&&is_string($_GET['rua_ops_notice'])?sanitize_key(wp_unslash($_GET['rua_ops_notice'])):'';
        echo '<div class="wrap"><h1>Remote Update Auditor — Operações</h1><p>Monitoramento, evidências e diagnóstico. Prioridade de investigação não é prova de vulnerabilidade ou comprometimento.</p>';
        if (isset($messages[$notice])) { echo '<div class="notice '.($notice==='error'?'notice-error':'notice-success').'"><p>'.esc_html($messages[$notice]).'</p></div>'; }
        echo '<h2>1. Monitoramento programado</h2><p>Desativado por padrão. A rotina envia o inventário elegível ao WordPress.org; no cron não há usuário administrativo e os indicadores de permissões não representam a interface. WP-Cron depende de tráfego ou disparo externo.</p>';
        self::open_form('settings');
        echo '<label for="rua-frequency">Periodicidade </label><select id="rua-frequency" name="frequency">';
        foreach (array('off'=>'Desativado','twicedaily'=>'Duas vezes ao dia','daily'=>'Diária','weekly'=>'Semanal') as $k=>$label) { echo '<option value="'.esc_attr($k).'"'.($s['frequency']===$k?' selected':'').'>'.esc_html($label).'</option>'; }
        echo '</select> <label><input type="checkbox" name="integrity" value="1"'.($s['integrity']?' checked':'').'> Verificar integridade de um componente por auditoria (rodízio)</label> ';
        self::button('Salvar'); echo '</form>';
        $next=self::on_main(static function(){return wp_next_scheduled(self::CRON);});
        echo '<p>Próxima execução: '.esc_html($next?wp_date('d/m/Y H:i:s',(int)$next):'Não agendada').'.</p>';
        echo '<h2>2. Comparação HTTP e evidências</h2><p>Reexecuta a auditoria com o mesmo payload via cURL e transporte nativo quando possível. Divergência de respostas não identifica isoladamente o callback responsável.</p>';
        self::open_form('probe'); self::button('Comparar API nativa e cURL'); echo '</form>';
        if ($r) { self::open_form('export');self::button('Exportar CSV','format','csv');self::button('Exportar PDF','format','pdf');echo '</form>'; }
        $find=array(); foreach ($r['findings']??self::findings($r) as $f) { $find[]=array($f['risk'],$f['id'],$f['reason']); }
        self::table(array('Prioridade','Componente','Evidência'),$find);
        $http=array();foreach($r['types']??array() as $type=>$group){if(isset($group['http_comparison'])){$c=$group['http_comparison'];$http[]=array($type,!empty($c['comparable'])?'Comparável':'Inconclusiva',$c['native_http']??'—',$c['differences'],$c['native_message']);}}
        self::table(array('Tipo','Comparação HTTP','HTTP nativo','Diferenças','Diagnóstico'),$http);
        $risk=array();foreach($rows as $id=>$row){if($row['risk']!=='info'){$risk[]=array($row['risk'],$id,$row['installed'],$row['official']??'',$row['visible']??'',$row['native_http_version']??'',$row['source']??'',$row['host']??'',$row['status']??'');}}
        self::table(array('Prioridade','Componente','Instalado','API','Visível','HTTP nativo','Fonte','Host declarado','Estado'),$risk);
        echo '<h2>3. Histórico (até 30 auditorias)</h2>';
        $hist=array();foreach(array_reverse($history) as $h){$hist[]=array(wp_date('d/m/Y H:i:s',$h['time']),$h['context'],count($h['rows']),count(array_filter($h['rows'],static function($x){return ($x['risk']??'')==='high';})),!empty($h['truncated'])?'Sim':'Não');}
        self::table(array('Data','Contexto','Componentes','Prioridade alta','Inventário truncado'),$hist);
        $events=array();foreach(array_reverse($history) as $h){foreach($h['findings']??array() as $f){$events[]=array(wp_date('d/m/Y H:i:s',$h['time']),$f['risk'],$f['id'],$f['reason']);if(count($events)>=300){break 2;}}}
        self::table(array('Data','Prioridade','Componente','Evidência histórica (últimas 300)'),$events);
        if ($history) {
            $ordered=array_reverse($history);
            $selected=isset($_GET['rua_history'])&&is_string($_GET['rua_history'])&&ctype_digit($_GET['rua_history'])?min(count($ordered)-1,(int)$_GET['rua_history']):0;
            echo '<h3>Inventário de uma auditoria histórica</h3><p>';
            foreach($ordered as $index=>$h){echo '<a class="button'.($index===$selected?' button-primary':'').'" style="margin:2px" href="'.esc_url(add_query_arg('rua_history',(string)$index,self::url())).'">'.esc_html(wp_date('d/m/Y H:i:s',$h['time'])).'</a> ';}
            echo '</p>';
            $details=array();foreach($ordered[$selected]['rows']??array() as $id=>$v){$details[]=array($id,$v['installed']??'',$v['official']??'',$v['raw']??'',$v['visible']??'',$v['status']??'',$v['risk']??'');}
            self::table(array('Componente','Instalado','API','Cache bruto','Visível','Estado','Prioridade'),$details);
        }
        if ($history || $integrity) { self::open_form('clear');self::button('Excluir histórico e integridade');echo '</form>'; }
        echo '<h2>4. Verificação de integridade e inteligência</h2><p>Selecione um componente do inventário atual. A integridade compara a versão instalada com checksums/ZIP públicos, somente para identidades reconhecidas na auditoria. WPScan exige token definido no wp-config.php (RUA_WPSCAN_TOKEN), autorização de uso do plano e consulta explícita; dados retornados não são armazenados nem exportados. Uma correspondência de slug não confirma identidade de um fork.</p>';
        if ($rows) {
            self::open_form('check');
            echo '<label for="rua-component">Componente </label><select id="rua-component" name="component">';
            foreach($rows as $id=>$row){echo '<option value="'.esc_attr($id).'">'.esc_html($row['name'].' — '.$row['installed']).'</option>';}
            echo '</select> ';
            self::button('Verificar integridade','kind','integrity');self::button('Consultar catálogo','kind','catalog');self::button('Consultar WPScan','kind','wpscan');echo '</form>';
        }
        $checks=array();foreach($integrity as $id=>$x){$checks[]=array($id,$x['version']??'',wp_date('d/m/Y H:i:s',(int)($x['time']??0)),$x['status']??'',$x['checked']??0,implode('; ',array_slice($x['issues']??array(),0,30))); }
        self::table(array('Componente','Versão verificada','Data','Estado','Arquivos','Diferenças / limites'),$checks);
        echo '<h2>5. Callbacks para investigação</h2><p>Heurísticas do nome e do código estático em arquivos registrados; não executam código adicional, não removem filtros e não comprovam supressão. Nenhum trecho de código é armazenado.</p>';
        $hooks=array(); $budget=20;
        foreach($r['hooks']['rows']??array() as $h){$risk=self::hook_risk($h);if($risk==='context'){continue;}
            $hints=$budget-- > 0 ? RUA_Checks::hints($h) : array('limite de inspeção');
            $hooks[]=array($risk,$h['hook'],$h['callback'],$h['file'].':'.$h['line'],implode(', ',$hints));
        }
        self::table(array('Prioridade','Hook','Callback','Arquivo','Indícios estáticos'),$hooks);
        echo '<h2>6. Atualização do próprio auditor</h2><p>Consulta e download manual de release estável do GitHub com SHA-256. Não instala automaticamente. O digest publicado pelo GitHub não constitui assinatura independente.</p>';
        self::open_form('check');self::button('Consultar release','kind','github');self::button('Baixar ZIP verificado','kind','github_download');echo '</form></div>';
    }
}
