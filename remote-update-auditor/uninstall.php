<?php
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }
$keys = array('rua_audit_report_v1','rua_ops_settings_v1','rua_ops_history_v1','rua_ops_integrity_v1');
if (is_multisite()) {
    foreach (get_networks(array('fields'=>'ids','number'=>0)) as $id) {
        foreach ($keys as $key) { delete_network_option((int)$id,$key); }
        $main=(int)get_main_site_id((int)$id);
        if ($main) {
            switch_to_blog($main);
            try { wp_clear_scheduled_hook('rua_scheduled_audit_v1'); delete_option('rua_ops_lock_v1'); }
            finally { restore_current_blog(); }
        }
    }
} else {
    wp_clear_scheduled_hook('rua_scheduled_audit_v1');
    foreach ($keys as $key) { delete_option($key); }
    delete_option('rua_ops_lock_v1');
}
