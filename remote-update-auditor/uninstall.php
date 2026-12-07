<?php
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }
if (is_multisite()) {
    $ids = get_networks(array('fields'=>'ids','number'=>0));
    foreach ($ids as $id) { delete_network_option((int) $id, 'rua_audit_report_v1'); }
} else { delete_option('rua_audit_report_v1'); }
