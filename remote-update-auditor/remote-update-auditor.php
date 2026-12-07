<?php
/**
 * Plugin Name: Remote Update Auditor
 * Description: Auditoria independente de atualizações de plugins e temas: API WordPress.org, transientes, filtros e ambiente.
 * Version: 1.1.0
 * Author: Remote Tech
 * Requires at least: 6.1
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Update URI: false
 * Text Domain: remote-update-auditor
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/includes/class-rua-audit.php';
require_once __DIR__ . '/includes/class-rua-admin.php';
require_once __DIR__ . '/includes/class-rua-checks.php';
require_once __DIR__ . '/includes/class-rua-reports.php';
require_once __DIR__ . '/includes/class-rua-operations.php';
RUA_Admin::init();
RUA_Operations::init();
register_activation_hook(__FILE__, static function () {
    // Restore an explicitly configured schedule after reactivation.
    RUA_Operations::reconcile_schedule(RUA_Operations::configuration()['frequency']);
});
register_deactivation_hook(__FILE__, array('RUA_Operations','deactivate'));
