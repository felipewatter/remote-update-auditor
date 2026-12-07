<?php
if (!defined('ABSPATH')) { exit; }

final class RUA_Audit {
    const VERSION = '1.1.0';
    const OPTION = 'rua_audit_report_v1';
    const MAX_BODY = 4194304;
    const ENDPOINTS = array(
        'plugins' => 'https://api.wordpress.org/plugins/update-check/1.1/',
        'themes'  => 'https://api.wordpress.org/themes/update-check/1.1/',
    );

    public static function str($v, $max = 300) {
        if (!is_scalar($v)) { return ''; }
        $s = trim(wp_strip_all_tags((string) $v));
        return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : wp_check_invalid_utf8(substr($s, 0, $max), true);
    }
    public static function map($value) {
        return is_object($value) || is_array($value) ? (array) $value : array();
    }
    public static function version($entry) {
        $e = self::map($entry);
        return self::str($e['new_version'] ?? $e['version'] ?? '', 100);
    }
    public static function newer($a, $b) {
        return $a !== '' && $b !== '' && version_compare($a, $b, '>');
    }
    public static function uri_source($uri, $type) {
        if (trim($uri) === '') { return 'unspecified'; }
        // An explicit Update URI outside WordPress.org (including literal false) opts out.
        $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $prefix = $type === 'plugins' ? '/plugins/' : '/themes/';
        if ($host === 'wordpress.org' && strpos($path, $prefix) === 0) { return 'org'; }
        return 'external';
    }
    public static function inventory() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $out = array('plugins' => array(), 'themes' => array());
        $payload = array('plugins' => array(), 'themes' => array());
        $active = array();
        foreach (get_plugins() as $id => $p) {
            $uri = (string) ($p['UpdateURI'] ?? '');
            $source = self::uri_source($uri, 'plugins');
            $on = is_plugin_active($id);
            $out['plugins'][$id] = array('name' => self::str($p['Name'] ?? $id), 'installed' => self::str($p['Version'] ?? '', 100), 'active' => $on, 'source' => $source, 'host' => self::str(parse_url($uri, PHP_URL_HOST) ?: '', 150));
            if ($source === 'external') { continue; }
            // Core-compatible identity headers only; no credentials, package URLs or options.
            $payload['plugins'][$id] = array_intersect_key($p, array_flip(array('Name','Title','Version','PluginURI','Author','AuthorName','AuthorURI','TextDomain','DomainPath','Network','RequiresWP','RequiresPHP','UpdateURI','RequiresPlugins')));
            if ($on) { $active[] = $id; }
        }
        $active_theme = (string) get_option('stylesheet');
        foreach (wp_get_themes() as $id => $theme) {
            $uri = (string) $theme->get('UpdateURI');
            $source = self::uri_source($uri, 'themes');
            $out['themes'][$id] = array('name' => self::str($theme->get('Name') ?: $id), 'installed' => self::str($theme->get('Version'), 100), 'active' => $id === $active_theme, 'source' => $source, 'host' => self::str(parse_url($uri, PHP_URL_HOST) ?: '', 150));
            if ($source === 'external') { continue; }
            $payload['themes'][$id] = array('Name' => $theme->get('Name'), 'Title' => $theme->get('Name'), 'Version' => $theme->get('Version'), 'Author' => $theme->get('Author'), 'Author URI' => $theme->get('AuthorURI'), 'UpdateURI' => $uri, 'Template' => $theme->get_template(), 'Stylesheet' => $theme->get_stylesheet());
        }
        $locale = array_values(array_unique(array_merge(array(get_locale()), get_available_languages())));
        $requests = array(
            'plugins' => array('plugins' => wp_json_encode(array('plugins' => (object) $payload['plugins'], 'active' => $active)), 'translations' => '[]', 'locale' => wp_json_encode($locale), 'all' => 'true'),
            'themes' => array('themes' => wp_json_encode(array('active' => isset($payload['themes'][$active_theme]) ? $active_theme : '', 'themes' => (object) $payload['themes'])), 'translations' => '[]', 'locale' => wp_json_encode($locale)),
        );
        return array($out, $requests, array('plugins' => count($payload['plugins']), 'themes' => count($payload['themes'])));
    }

    public static function snapshot($value, $source) {
        $v = self::map($value);
        $result = array('source' => $source, 'present' => is_object($value) || is_array($value), 'last_checked' => isset($v['last_checked']) && is_numeric($v['last_checked']) ? max(0, (int) $v['last_checked']) : 0, 'response' => array(), 'no_update' => array(), 'checked' => array());
        foreach (array('response','no_update','checked') as $field) {
            foreach (self::map($v[$field] ?? null) as $id => $entry) {
                if (!is_string($id)) { continue; }
                $result[$field][$id] = $field === 'checked' ? self::str($entry, 100) : self::version($entry);
            }
        }
        return $result;
    }
    public static function raw_snapshot($type) {
        $key = 'update_' . $type;
        if (wp_using_ext_object_cache()) {
            $found = false;
            $value = wp_cache_get($key, 'site-transient', false, $found);
            return self::snapshot($found ? $value : false, 'cache de objetos (site-transient)');
        }
        global $wpdb;
        $opt = '_site_transient_' . $key;
        // Direct read: avoids option/transient read filters. No writes or cache eviction.
        if (is_multisite()) {
            $raw = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s LIMIT 1", get_current_network_id(), $opt));
        } else {
            $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $opt));
        }
        $value = false;
        if (is_string($raw) && strlen($raw) <= 16777216 && is_serialized($raw)) {
            // Only core stdClass entries, not arbitrary PHP classes.
            $value = @unserialize(trim($raw), array('allowed_classes' => array('stdClass'), 'max_depth' => 64));
        }
        return self::snapshot($value, 'banco de dados (leitura direta)');
    }
    private static function empty_api($transport, $message, $code = 0) {
        return array('ok' => false, 'transport' => $transport, 'independent' => $transport === 'cURL direto', 'http' => (int) $code, 'message' => self::str($message, 400), 'updates' => array(), 'no_update' => array());
    }
    public static function parse_response($type, $body, $code, $transport) {
        if (!isset(self::ENDPOINTS[$type])) { return self::empty_api($transport, 'Tipo de consulta inválido.'); }
        if ((int) $code !== 200) { return self::empty_api($transport, 'Resposta HTTP diferente de 200.', $code); }
        if (!is_string($body) || strlen($body) > self::MAX_BODY) { return self::empty_api($transport, 'Resposta ausente ou acima do limite de 4 MiB.', $code); }
        $data = json_decode($body, true, 64);
        if (!is_array($data) || !isset($data[$type], $data['no_update']) || !is_array($data[$type]) || !is_array($data['no_update'])) {
            return self::empty_api($transport, 'JSON inválido ou formato inesperado da API.', $code);
        }
        $out = self::empty_api($transport, 'Resposta válida da API.', $code);
        $out['ok'] = true;
        foreach (array($type => 'updates', 'no_update' => 'no_update') as $from => $to) {
            foreach ($data[$from] as $id => $entry) {
                if (is_string($id) && (is_array($entry) || is_object($entry))) { $out[$to][$id] = self::version($entry); }
            }
        }
        return $out;
    }
    public static function query($type, $body, $count, $force_native = false) {
        if (!isset(self::ENDPOINTS[$type])) { return self::empty_api('não executado', 'Tipo inválido.'); }
        if (!$count) { return self::empty_api('não necessário', 'Nenhum componente elegível para a consulta pública.'); }
        $url = self::ENDPOINTS[$type];
        // Respect explicit WordPress outbound restrictions rather than bypass administrator policy.
        if (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL) {
            if (!class_exists('WP_Http') || (new WP_Http())->block_request($url)) {
                return self::empty_api('bloqueado por política', 'WP_HTTP_BLOCK_EXTERNAL não permite o host api.wordpress.org.');
            }
        }
        $ua = 'WordPress/' . get_bloginfo('version') . '; Remote-Update-Auditor/' . self::VERSION;
        $encoded = http_build_query($body, '', '&', PHP_QUERY_RFC3986);
        $proxy = (defined('WP_PROXY_HOST') && WP_PROXY_HOST) || (defined('WP_PROXY_PORT') && WP_PROXY_PORT);
        if (function_exists('curl_init') && function_exists('curl_exec') && !$proxy && !$force_native) {
            $transport = 'cURL direto';
            $ch = curl_init($url);
            if (!$ch) { return self::empty_api($transport, 'Não foi possível iniciar cURL.'); }
            $buf = '';
            $too_big = false;
            $opts = array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $encoded, CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'), CURLOPT_USERAGENT => $ua, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$buf, &$too_big) {
                if (strlen($buf) + strlen($chunk) > self::MAX_BODY) { $too_big = true; return 0; }
                $buf .= $chunk;
                return strlen($chunk);
            });
            if (defined('CURLOPT_PROTOCOLS_STR')) { $opts[CURLOPT_PROTOCOLS_STR] = 'HTTPS'; }
            elseif (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS; }
            $ca = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
            if (is_readable($ca)) { $opts[CURLOPT_CAINFO] = $ca; }
            if (!curl_setopt_array($ch, $opts)) { curl_close($ch); return self::empty_api($transport, 'Falha ao configurar transporte TLS.'); }
            $success = curl_exec($ch);
            $err = curl_errno($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($success === false || $err) {
                // Do not expose server/proxy credentials or arbitrary response contents in reports.
                return self::empty_api($transport, $too_big ? 'Resposta excedeu 4 MiB.' : 'Falha cURL, código ' . $err . ' (verificar DNS, conexão, TLS e firewall).', $code);
            }
            return self::parse_response($type, $buf, $code, $transport);
        }
        $transport = 'HTTP do WordPress (não independente)';
        $res = wp_remote_post($url, array('timeout' => $force_native ? 5 : 10, 'redirection' => 0, 'sslverify' => true, 'reject_unsafe_urls' => true, 'limit_response_size' => self::MAX_BODY, 'user-agent' => $ua, 'headers' => array('Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'), 'body' => $encoded));
        if (is_wp_error($res)) { return self::empty_api($transport, 'Falha na API HTTP do WordPress: ' . self::str($res->get_error_code(), 80)); }
        $out = self::parse_response($type, wp_remote_retrieve_body($res), wp_remote_retrieve_response_code($res), $transport);
        $out['message'] .= $force_native ? ' Comparação solicitada via transporte nativo; filtros podem interferir.' : ($proxy ? ' Proxy WordPress configurado; filtros HTTP podem interferir.' : ' cURL PHP indisponível; filtros HTTP podem interferir.');
        return $out;
    }

    public static function compare($id, $item, $api, $raw, $visible) {
        $installed = $item['installed'];
        $v_present = array_key_exists($id, $visible['response']);
        $r_present = array_key_exists($id, $raw['response']);
        $v = $visible['response'][$id] ?? '';
        $r = $raw['response'][$id] ?? '';
        $v_new = self::newer($v, $installed);
        $r_new = self::newer($r, $installed);
        $a = $api['updates'][$id] ?? '';
        $n = $api['no_update'][$id] ?? '';
        $a_new = $api['ok'] && $item['source'] !== 'external' && self::newer($a, $installed);
        $status = 'unknown'; $reason = 'A API não retornou correspondência conclusiva para este identificador.';
        $api_version = '';
        $raw_diff = $r_new && (!$v_new || self::newer($r, $v));
        if ($item['source'] === 'external') {
            $status = 'external'; $reason = 'Update URI externo ou desativado; consultar fornecedor, licença ou mecanismo privado.';
        } elseif (!$api['ok']) {
            $status = 'error'; $reason = 'Consulta pública não concluída; não é possível afirmar se está atualizado.';
            if ($v_new) { $reason .= ' Existe versão superior registrada no painel.'; }
        } elseif ($installed === '') {
            $status = 'unknown'; $reason = 'Versão instalada ausente ou inválida.';
        } elseif ($a_new) {
            $api_version = $a;
            if ($v_new && !self::newer($a, $v)) {
                $status = 'update'; $reason = 'Atualização pública também disponível no transiente visível.';
            } else {
                $status = 'mismatch';
                $reason = $raw_diff && !self::newer($a, $r) ? 'O cache bruto contém a versão pública, mas a leitura normal não a expõe. Investigar filtros de leitura/cache.' : 'A API retorna versão superior à exibida pelo WordPress. Investigar cache desatualizado, filtros de gravação ou HTTP.';
                if (!$api['independent']) { $reason .= ' Transporte sujeito aos filtros HTTP do WordPress.'; }
            }
        } elseif ($n !== '' && !self::newer($n, $installed) && !array_key_exists($id, $api['updates'])) {
            $api_version = $n;
            $status = $v_new ? 'native' : 'current';
            $reason = $v_new ? 'WordPress.org não indica atualização superior; o painel pode ter fonte privada ou cache anterior.' : 'A API pública reconheceu o componente e não indicou versão superior.';
        } elseif ($v_new) {
            $status = 'native'; $reason = 'Versão superior no transiente nativo, sem confirmação pública; pode ser atualização privada.';
        }
        if ($raw_diff && $status !== 'mismatch') { $reason .= ' O cache bruto indica versão superior à leitura normal.'; }
        if (($r_present && !$r_new) || ($v_present && !$v_new)) { $reason .= ' Existe registro de atualização sem versão superior válida em pelo menos uma camada.'; }
        if ($a_new && $item['source'] === 'unspecified') { $reason .= ' Confirme a identidade do pacote antes de instalar (sem Update URI explícito).'; }
        return array_merge($item, array('id' => $id, 'official' => $api_version, 'official_update' => $a_new, 'raw' => $r, 'visible' => $v, 'raw_update' => $r_new, 'visible_update' => $v_new, 'raw_present' => $r_present, 'visible_present' => $v_present, 'raw_checked' => $raw['checked'][$id] ?? '', 'visible_checked' => $visible['checked'][$id] ?? '', 'raw_diff' => $raw_diff, 'status' => $status, 'reason' => $reason));
    }

    public static function hooks() {
        global $wp_filter;
        $names = array('pre_http_request','http_request_args','http_response','http_request_host_is_external','http_request_reject_unsafe_urls','https_ssl_verify','http_api_curl','http_api_debug','wp_http_validate_url','wp_get_update_data','all_plugins','plugins_list','show_advanced_plugins','pre_option','pre_site_option','map_meta_cap','user_has_cap','auto_update_plugin','auto_update_theme','automatic_updater_disabled','file_mod_allowed','plugins_update_check_locales','themes_update_check_locales','wp_update_plugins','wp_update_themes','admin_menu','network_admin_menu');
        foreach (array('plugins','themes') as $t) {
            $k = 'update_' . $t; $opt = '_site_transient_' . $k;
            foreach (array('pre_site_transient_','site_transient_','pre_set_site_transient_','expiration_of_site_transient_','set_site_transient_','delete_site_transient_','deleted_site_transient_') as $prefix) { $names[] = $prefix . $k; }
            foreach (array('pre_option_','option_','pre_site_option_','site_option_','pre_update_option_','pre_update_site_option_','default_option_','default_site_option_') as $prefix) { $names[] = $prefix . $opt; }
        }
        foreach (array_keys((array) $wp_filter) as $name) { if (strpos($name, 'update_plugins_') === 0 || strpos($name, 'update_themes_') === 0) { $names[] = $name; } }
        $rows = array(); $total = 0;
        $names = array_values(array_unique($names));
        // Keep update/transient evidence before noisy menu registrations when the cap is reached.
        $names = array_merge(array_diff($names,array('admin_menu','network_admin_menu')),array('admin_menu','network_admin_menu'));
        foreach ($names as $name) {
            if (!isset($wp_filter[$name]) || !is_object($wp_filter[$name]) || !isset($wp_filter[$name]->callbacks)) { continue; }
            foreach ($wp_filter[$name]->callbacks as $priority => $group) {
                foreach ($group as $callback) {
                    $total++;
                    if (count($rows) >= 500) { continue; }
                    $cb = self::callback($callback['function'] ?? null);
                    $rows[] = array_merge(array('hook' => self::str($name), 'priority' => (int) $priority), $cb);
                }
            }
        }
        return array('total' => $total, 'rows' => $rows);
    }
    public static function callback($fn) {
        $name = 'Callback desconhecido'; $file = ''; $line = 0;
        try {
            if ($fn instanceof Closure) { $name = 'Closure'; $ref = new ReflectionFunction($fn); }
            elseif (is_string($fn) && strpos($fn, '::') !== false) { $name = $fn; list($class, $method) = explode('::', $fn, 2); $ref = new ReflectionMethod($class, $method); }
            elseif (is_string($fn)) { $name = $fn; $ref = new ReflectionFunction($fn); }
            elseif (is_array($fn) && count($fn) === 2) { $class = is_object($fn[0]) ? get_class($fn[0]) : $fn[0]; $name = $class . '::' . $fn[1]; $ref = new ReflectionMethod($fn[0], $fn[1]); }
            elseif (is_object($fn) && is_callable($fn)) { $name = get_class($fn) . '::__invoke'; $ref = new ReflectionMethod($fn, '__invoke'); }
            if (isset($ref)) { $file = (string) $ref->getFileName(); $line = (int) $ref->getStartLine(); }
        } catch (Throwable $e) { /* Unresolvable callback is still worth listing. */ }
        $file = str_replace('\\','/',$file);
        $origin = 'desconhecida'; $relative = $file ? basename($file) : '—';
        $roots = array();
        if (defined('WPMU_PLUGIN_DIR')) { $roots['MU-plugin'] = WPMU_PLUGIN_DIR; }
        if (defined('WP_PLUGIN_DIR')) { $roots['plugin'] = WP_PLUGIN_DIR; }
        if (defined('WP_CONTENT_DIR')) { $roots['tema/conteúdo'] = WP_CONTENT_DIR; }
        $roots['core/raiz WordPress'] = ABSPATH;
        foreach ($roots as $label => $root) {
            $prefix = rtrim(str_replace('\\','/',$root),'/') . '/';
            if ($file !== '' && strpos($file, $prefix) === 0) { $origin = $label; $relative = substr($file, strlen($prefix)); break; }
        }
        return array('callback' => self::str($name), 'origin' => $origin, 'file' => self::str($relative), 'line' => $line);
    }
    public static function environment() {
        $constants = array();
        foreach (array('DISALLOW_FILE_MODS','DISALLOW_FILE_EDIT','AUTOMATIC_UPDATER_DISABLED','WP_AUTO_UPDATE_CORE','DISABLE_WP_CRON','ALTERNATE_WP_CRON','WP_HTTP_BLOCK_EXTERNAL','WP_ACCESSIBLE_HOSTS','WP_CACHE') as $key) {
            $constants[$key] = !defined($key) ? 'não definida' : (is_bool(constant($key)) ? (constant($key) ? 'true' : 'false') : self::str(constant($key)));
        }
        $mu = array(); $dropins = array();
        foreach (get_mu_plugins() as $id => $p) { $mu[] = array('id' => self::str($id), 'name' => self::str($p['Name'] ?? $id)); }
        foreach (get_dropins() as $id => $p) { $dropins[] = array('id' => self::str($id), 'name' => self::str($p['Name'] ?? $id)); }
        $cron = array();
        foreach (array('wp_update_plugins','wp_update_themes','wp_version_check') as $hook) { $cron[$hook] = (int) wp_next_scheduled($hook); }
        return array('wp' => self::str(get_bloginfo('version')), 'php' => PHP_VERSION, 'multisite' => is_multisite(), 'object_cache' => wp_using_ext_object_cache(), 'curl' => function_exists('curl_init') && function_exists('curl_exec'), 'wp_proxy' => (bool) ((defined('WP_PROXY_HOST') && WP_PROXY_HOST) || (defined('WP_PROXY_PORT') && WP_PROXY_PORT)), 'capabilities' => array('update_plugins' => current_user_can('update_plugins'), 'update_themes' => current_user_can('update_themes')), 'constants' => $constants, 'cron' => $cron, 'mu_plugins' => $mu, 'dropins' => $dropins);
    }
    public static function http_disagreement($id,$api,$native,$source) {
        if (!$native || empty($api['ok']) || empty($native['ok']) || $source==='external') { return false; }
        return ($api['updates'][$id]??null)!==($native['updates'][$id]??null) || ($api['no_update'][$id]??null)!==($native['no_update'][$id]??null);
    }

    public static function run($probe_http = false, $context = 'manual') {
        $started = microtime(true);
        list($inventory, $requests, $counts) = self::inventory();
        $env = self::environment();
        $hooks = self::hooks();
        $types = array();
        // Capture both layers before external requests; no native update cache is modified.
        foreach (array('plugins','themes') as $type) {
            $raw = self::raw_snapshot($type);
            $visible = self::snapshot(get_site_transient('update_' . $type), 'get_site_transient (leitura normal)');
            $types[$type] = array('raw' => $raw, 'visible' => $visible);
        }
        // wp_get_update_data powers the update badge and applies its own filter.
        $ui_counts = array();
        try {
            $ui = $context === 'cron' ? array() : self::map(wp_get_update_data());
            $ui_counts = self::map($ui['counts'] ?? null);
        } catch (Throwable $e) { /* Malformed third-party data: report unavailable. */ }
        foreach ($types as $type => &$group) {
            $expected = $context === 'cron' ? null : ($env['capabilities']['update_' . $type] ? count($group['visible']['response']) : 0);
            $actual = isset($ui_counts[$type]) && is_numeric($ui_counts[$type]) ? (int) $ui_counts[$type] : null;
            $group['ui_count'] = array('expected' => $expected, 'reported' => $actual, 'diff' => $actual !== null && $actual !== $expected);
            try { $api = self::query($type, $requests[$type], $counts[$type]); }
            catch (Throwable $e) { $api = self::empty_api('falha de transporte', 'Exceção na consulta: ' . get_class($e)); }
            $native = null;
            if ($probe_http && $api['independent']) {
                try { $native = self::query($type, $requests[$type], $counts[$type], true); }
                catch (Throwable $e) { $native = self::empty_api('HTTP do WordPress (não independente)', 'Consulta nativa inconclusiva.'); }
            }
            $rows = array(); $different = 0;
            foreach ($inventory[$type] as $id => $item) {
                $row = self::compare($id, $item, $api, $group['raw'], $group['visible']);
                $row['http_diff'] = false;
                if ($native && $native['ok'] && $api['ok'] && $item['source'] !== 'external') {
                    $row['native_http_version'] = $native['updates'][$id] ?? $native['no_update'][$id] ?? '';
                    $row['http_diff'] = self::http_disagreement($id,$api,$native,$item['source']);
                    if ($row['http_diff']) { $different++; $row['reason'] .= ' Respostas cURL e HTTP nativo divergem para o mesmo payload; investigar sem atribuir causa automaticamente.'; }
                }
                $rows[] = $row;
            }
            if ($probe_http) {
                $group['http_comparison'] = array('performed'=>$native!==null,'comparable'=>$native!==null && $native['ok'] && $api['ok'],'differences'=>$different,
                    'native_http'=>$native['http']??null,'native_ok'=>$native['ok']??false,'native_message'=>$native['message']??'cURL independente indisponível; comparação não executada.');
            }
            $rank = array('mismatch'=>0,'update'=>2,'native'=>3,'error'=>4,'unknown'=>5,'external'=>6,'current'=>7);
            usort($rows, static function ($a,$b) use ($rank) { $a_rank = $a['raw_diff'] ? 0 : ($rank[$a['status']] ?? 9); $b_rank = $b['raw_diff'] ? 0 : ($rank[$b['status']] ?? 9); return ($a_rank <=> $b_rank) ?: strcasecmp($a['name'],$b['name']); });
            $group['api'] = $api; $group['rows'] = $rows; $group['sent'] = $counts[$type];
            // Retain only relevant normalized inventory and timestamps, never package URLs.
            foreach (array('raw','visible') as $layer) { unset($group[$layer]['response'], $group[$layer]['no_update'], $group[$layer]['checked']); }
            unset($group['api']['updates'], $group['api']['no_update']);
        }
        unset($group);
        return array('schema' => 1, 'auditor' => self::VERSION, 'time' => time(), 'duration' => round(microtime(true) - $started, 2), 'context' => $context, 'environment' => $env, 'hooks' => $hooks, 'types' => $types);
    }
    public static function save($report) {
        return is_multisite() ? update_site_option(self::OPTION, $report) : update_option(self::OPTION, $report, false);
    }
    public static function load() {
        $r = is_multisite() ? get_site_option(self::OPTION, array()) : get_option(self::OPTION, array());
        return is_array($r) && ($r['schema'] ?? null) === 1 && isset($r['types'], $r['environment'], $r['hooks']) ? $r : array();
    }
    public static function delete() { return is_multisite() ? delete_site_option(self::OPTION) : delete_option(self::OPTION); }
}
