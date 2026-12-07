<?php
$root=realpath($argv[1]??'');
if (!$root || !is_file($root.'/wp-config.php')) { throw new RuntimeException('Expected disposable WordPress'); }
define('WP_USE_THEMES',false);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/';
require $root.'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
require_once ABSPATH.'wp-admin/includes/update.php';
function it($condition,$message){if(!$condition){throw new RuntimeException('FAIL: '.$message);}echo 'PASS: '.$message.PHP_EOL;}
add_filter('pre_http_request',static function($pre,$args,$url){
    if ($url==='https://api.wordpress.org/plugins/update-check/1.1/') {
        $data=array('plugins'=>array('rua-fixture/rua-fixture.php'=>array('new_version'=>'2.0','plugin'=>'rua-fixture/rua-fixture.php')),'no_update'=>(object)array());
    } elseif ($url==='https://api.wordpress.org/themes/update-check/1.1/') { $data=array('themes'=>(object)array(),'no_update'=>(object)array()); }
    else { return new WP_Error('fixture_no_network'); }
    return array('headers'=>array(),'body'=>wp_json_encode($data),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
},1,3);
$user=get_user_by('login','rua-admin');
it($user instanceof WP_User,'real admin exists');
wp_set_current_user($user->ID);
$activated=activate_plugin('remote-update-auditor/remote-update-auditor.php');
it(!is_wp_error($activated)&&class_exists('RUA_Operations'),'plugin activates in WordPress');
it(RUA_Audit::VERSION==='1.1.0','version header and engine updated');
$dir=WP_PLUGIN_DIR.'/rua-fixture';
mkdir($dir);
file_put_contents($dir.'/rua-fixture.php',"<?php\n/*\nPlugin Name: RUA fixture\nVersion: 1.0\n*/\n");
wp_clean_plugins_cache(false);
$transient=(object)array('last_checked'=>time(),'checked'=>array('rua-fixture/rua-fixture.php'=>'1.0'),'response'=>array('rua-fixture/rua-fixture.php'=>(object)array('new_version'=>'2.0')),'no_update'=>array());
set_site_transient('update_plugins',$transient);
set_site_transient('update_themes',(object)array('last_checked'=>time(),'checked'=>array(),'response'=>array(),'no_update'=>array()));
$r=RUA_Operations::execute('manual',false);
$key='plugins:rua-fixture/rua-fixture.php';
it(RUA_Operations::flatten($r)[$key]['visible_update'],'fixture update visible before suppression');
add_filter('site_transient_update_plugins',static function($value){
    if (!is_object($value)) { return $value; }
    $clone=clone $value;unset($clone->response['rua-fixture/rua-fixture.php']);return $clone;
},99);
$r=RUA_Operations::execute('manual',false);
$row=RUA_Operations::flatten($r)[$key];
it($row['raw_diff']&&$row['status']==='mismatch'&&$row['risk']==='high','real native transient filter hides update; auditor detects it');
it(count(RUA_Operations::history())===2,'history persisted in real database');
$events=array_filter($r['findings'],static function($x){return ($x['id']??'')==='plugins:rua-fixture/rua-fixture.php'&&isset($x['before']);});
it(count($events)===1,'disappearance event persisted');
it(RUA_Operations::reconcile_schedule('daily')&&wp_get_scheduled_event(RUA_Operations::CRON)->schedule==='daily','real WP-Cron event scheduled');
$first=wp_next_scheduled(RUA_Operations::CRON);
it(RUA_Operations::reconcile_schedule('daily')&&wp_next_scheduled(RUA_Operations::CRON)===$first,'schedule reconciliation idempotent');
RUA_Operations::put(RUA_Operations::SETTINGS,array('frequency'=>'daily','integrity'=>false));
wp_set_current_user(0);
RUA_Operations::cron();
$r=RUA_Audit::load();
it($r['context']==='cron'&&$r['types']['plugins']['ui_count']['reported']===null,'cron context does not claim authenticated UI counters');
it(count(RUA_Operations::history())===3,'scheduled history persisted');
it(RUA_Operations::reconcile_schedule('off')&&!wp_next_scheduled(RUA_Operations::CRON),'schedule disabled');
$pdf=RUA_Reports::pdf(RUA_Reports::lines($r,RUA_Operations::history(),array()));
file_put_contents(dirname($root).'/rua-fixture.pdf',$pdf);
it(substr($pdf,0,8)==='%PDF-1.4','real report PDF generated');
define('WP_UNINSTALL_PLUGIN',true);
require WP_PLUGIN_DIR.'/remote-update-auditor/uninstall.php';
it(RUA_Audit::load()===array()&&RUA_Operations::history()===array()&&!wp_next_scheduled(RUA_Operations::CRON),'uninstall removes own data and cron');
echo "PASS: isolated WordPress lifecycle complete\n";
