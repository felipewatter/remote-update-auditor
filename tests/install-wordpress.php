<?php
$root=realpath($argv[1]??'');
if (!$root || !is_file($root.'/wp-settings.php') || is_file($root.'/wp-config.php')) { throw new RuntimeException('Expected pristine disposable WordPress'); }
$config=<<<'CONFIG'
<?php
define('DB_NAME','rua');
define('DB_USER','rua');
define('DB_PASSWORD','fixture-only');
define('DB_HOST','127.0.0.1:3306');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
define('WP_DEBUG',true);
define('WP_DEBUG_DISPLAY',false);
define('WP_PROXY_HOST','127.0.0.1');
define('WP_PROXY_PORT',9);
define('DISABLE_WP_CRON',true);
define('WP_HOME','http://localhost');
define('WP_SITEURL','http://localhost');
$table_prefix='ruatest_';
if (!defined('ABSPATH')) { define('ABSPATH',__DIR__.'/'); }
require_once ABSPATH.'wp-settings.php';
CONFIG;
file_put_contents($root.'/wp-config.php',$config);
define('WP_INSTALLING',true);
define('WP_USE_THEMES',false);
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REQUEST_URI']='/';
require $root.'/wp-load.php';
require ABSPATH.'wp-admin/includes/upgrade.php';
add_filter('pre_wp_mail',static function(){return true;});
add_filter('pre_http_request',static function(){return new WP_Error('fixture_no_network');});
$result=wp_install('Disposable RUA test','rua-admin','admin@example.test',false,'',wp_generate_password(32,true,true));
if (empty($result['user_id'])) { throw new RuntimeException('Install failed'); }
echo "PASS: disposable WordPress installed\n";
