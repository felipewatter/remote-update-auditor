<?php
// Isolated WordPress function fixtures; no real WordPress installation or network.
error_reporting(E_ALL); ini_set('display_errors','1');
set_error_handler(static function($n,$s,$f,$l) { if (!(error_reporting() & $n)) return false; throw new ErrorException($s,0,$n,$f,$l); });
// Force mocked WP HTTP transport even on runners with cURL enabled.
define('WP_PROXY_HOST', 'fixture.invalid');
define('ABSPATH', __DIR__ . '/wp/'); define('WPINC','wp-includes'); define('WP_CONTENT_DIR', ABSPATH.'wp-content'); define('WP_PLUGIN_DIR', WP_CONTENT_DIR.'/plugins'); define('WPMU_PLUGIN_DIR', WP_CONTENT_DIR.'/mu-plugins');
function wp_strip_all_tags($s){return strip_tags($s);} function wp_check_invalid_utf8($s,$strip=false){return $s;} function wp_json_encode($v,$f=0){return json_encode($v,$f);}
function get_plugins(){return array('test/test.php'=>array('Name'=>'Fixture plugin','Version'=>'1.0','UpdateURI'=>''),'private/p.php'=>array('Name'=>'Private <script>','Version'=>'2.0','UpdateURI'=>'https://vendor.example/update'),'current/c.php'=>array('Name'=>'Current','Version'=>'3.1','UpdateURI'=>''));}
function is_plugin_active($id){return $id==='test/test.php';} function get_option($key,$default=false){return $key==='stylesheet'?'fixture-theme':($GLOBALS['report']??$default);} function get_locale(){return 'pt_BR';} function get_available_languages(){return ['pt_BR'];}
class FixtureTheme {function get($key){return ['Name'=>'Fixture theme','Version'=>'1.0','UpdateURI'=>'','Author'=>'Tester','AuthorURI'=>''][ $key ]??'';}function get_template(){return 'fixture-theme';} function get_stylesheet(){return 'fixture-theme';}}
function wp_get_themes(){return ['fixture-theme'=>new FixtureTheme];} function get_mu_plugins(){return ['test-mu.php'=>['Name'=>'MU fixture']];} function get_dropins(){return ['object-cache.php'=>['Name'=>'Cache fixture']];}
function wp_using_ext_object_cache(){return $GLOBALS['external_cache']??false;} function is_multisite(){return $GLOBALS['multisite']??false;} function get_current_network_id(){return 1;}
function is_serialized($x){return is_string($x)&&substr($x,0,2)==='O:';}
class FixtureDB {public $options='wp_options';public $sitemeta='wp_sitemeta';function prepare($q,...$p){return implode(' ',[$q,...$p]);}function get_var($q){return serialize(strpos($q,'update_plugins')!==false?$GLOBALS['raw_plugins']:$GLOBALS['raw_themes']);}}
$wpdb=new FixtureDB;
function wp_cache_get($key,$group,$force=false,&$found=null){$found=$key==='update_plugins';return $found?$GLOBALS['raw_plugins']:false;}
function get_site_transient($k){return $k==='update_plugins'?$GLOBALS['visible_plugins']:$GLOBALS['raw_themes'];}
function get_bloginfo($k){return '6.8';} function current_user_can($k){return $GLOBALS['permitted']??true;} function wp_next_scheduled($hook){return time()+100;}
function wp_get_update_data(){return ['counts'=>['plugins'=>0,'themes'=>0]];}
function wp_remote_post($url,$opts){$GLOBALS['http_requests'][]=[$url,$opts]; if(strpos($url,'plugins')!==false){return ['code'=>200,'body'=>json_encode(['plugins'=>['test/test.php'=>['new_version'=>'1.2']],'no_update'=>['current/c.php'=>['new_version'=>'3.1']]])];}return ['code'=>200,'body'=>json_encode(['themes'=>['fixture-theme'=>['new_version'=>'1.1']],'no_update'=>[]])];}
function is_wp_error($x){return false;} function wp_remote_retrieve_body($r){return $r['body'];} function wp_remote_retrieve_response_code($r){return $r['code'];}
function update_option($k,$r,$autoload){$GLOBALS['report']=$r;return true;} function delete_option($k){unset($GLOBALS['report']);return true;} function get_site_option($k,$d){return get_option($k,$d);} function update_site_option($k,$r){return update_option($k,$r,false);} function delete_site_option($k){return delete_option($k);}
function is_admin(){return true;} function is_network_admin(){return true;} function is_super_admin(){return true;} function add_action(...$args){} function add_management_page(...$args){return 'tools_page_remote-update-auditor';} function add_submenu_page(...$args){return 'settings_page_remote-update-auditor';}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function admin_url($s){return 'https://fixture.test/wp-admin/'.$s;} function network_admin_url($s){return 'https://fixture.test/wp-admin/network/'.$s;} function wp_nonce_field($s){echo '<input name="_wpnonce" value="fixture">';} function wp_date($f,$t){return date($f,$t);} function sanitize_key($s){return $s;} function wp_unslash($s){return $s;} function wp_die(...$args){throw new RuntimeException('wp_die');}
function fake_update_hook($t){return $t;}
$wp_filter=['site_transient_update_plugins'=>(object)['callbacks'=>[10=>[['function'=>'fake_update_hook']]]]];
$raw_plugins=(object)['response'=>['test/test.php'=>(object)['new_version'=>'1.2','package'=>'https://secret.test/?token=abc'],'private/p.php'=>(object)['new_version'=>'2.1']],'checked'=>['test/test.php'=>'1.0','current/c.php'=>'3.1'],'last_checked'=>100];
$visible_plugins=(object)['response'=>['private/p.php'=>(object)['new_version'=>'2.1']],'checked'=>['test/test.php'=>'1.0'],'last_checked'=>100];
$raw_themes=(object)['response'=>['fixture-theme'=>['new_version'=>'1.1']],'last_checked'=>100];
require dirname(__DIR__).'/remote-update-auditor/includes/class-rua-audit.php';
require dirname(__DIR__).'/remote-update-auditor/includes/class-rua-admin.php';
$tests=0;function test($v,$label){global $tests;if(!$v){throw new RuntimeException('FAIL: '.$label);} $tests++;echo 'PASS: '.$label.PHP_EOL;}
function lookup($rows,$id){foreach($rows as $r) if($r['id']===$id) return $r;throw new RuntimeException('No row');}
function snap($response=[]){return RUA_Audit::snapshot((object)['response'=>$response],'fixture');}
function api($updates=[],$no=[],$ok=true,$ind=true){return ['updates'=>$updates,'no_update'=>$no,'ok'=>$ok,'independent'=>$ind];}
$item=['installed'=>'1.0','name'=>'Foo','active'=>true,'source'=>'unspecified','host'=>''];$id='foo/foo.php';
$empty=snap(); $one=snap([$id=>['new_version'=>'2.0']]);
test(RUA_Audit::uri_source('false','plugins')==='external','explicit no-update URI');
test(RUA_Audit::uri_source('https://wordpress.org/plugins/foo/','plugins')==='org','official plugin URI');
test(RUA_Audit::uri_source('https://wordpress.org.evil.test/plugins/foo/','plugins')==='external','host suffix attack not official');
test(RUA_Audit::uri_source('https://wordpress.org/themes/foo/','themes')==='org','official theme URI');
test(RUA_Audit::uri_source('','plugins')==='unspecified','missing update URI');
test(RUA_Audit::compare($id,$item,api([$id=>'2.0']),$one,$empty)['status']==='mismatch','public update suppressed in visible cache');
test(RUA_Audit::compare($id,$item,api([$id=>'2.0']),$one,$empty)['raw_diff'],'raw vs filtered read mismatch');
test(RUA_Audit::compare($id,$item,api([$id=>'2.0']),$empty,$empty)['status']==='mismatch','public update missing in both layers');
test(RUA_Audit::compare($id,$item,api([$id=>'2.0']),$one,$one)['status']==='update','public and visible agree');
test(RUA_Audit::compare($id,$item,api([],[$id=>'1.0']),$empty,$empty)['status']==='current','explicit no_update only');
test(RUA_Audit::compare($id,$item,api(),$empty,$empty)['status']==='unknown','missing API identity not current');
test(RUA_Audit::compare($id,$item,api([],[],false),$empty,$empty)['status']==='error','failed API not current');
test(RUA_Audit::compare($id,$item,api(),$empty,$one)['status']==='native','vendor or native-only update');
$external=$item;$external['source']='external';test(RUA_Audit::compare($id,$external,api([$id=>'2.0']),$empty,$one)['status']==='external','external URI never claimed public');
test(RUA_Audit::compare($id,$item,api([$id=>'3.0']),$one,$one)['status']==='mismatch','panel version behind public version');
test(RUA_Audit::compare($id,$item,api([$id=>'2.0']),$one,$empty)['official']==='2.0','public version retained');
test(RUA_Audit::parse_response('plugins','<html>',200,'cURL direto')['ok']===false,'HTML HTTP200 rejected');
test(RUA_Audit::parse_response('plugins','{"plugins":[],"no_update":[]}',403,'cURL direto')['ok']===false,'non-200 rejected');
test(RUA_Audit::parse_response('plugins','{"plugins":[]}',200,'cURL direto')['ok']===false,'invalid response schema rejected');
test(RUA_Audit::parse_response('plugins','{"plugins":{"foo/foo.php":{"new_version":"2.0","package":"secret"}},"no_update":[]}',200,'cURL direto')['updates'][$id]==='2.0','valid official response parsed');
test(RUA_Audit::parse_response('themes','{"themes":{},"no_update":{}}',200,'cURL direto')['ok'],'empty but valid API response');
test(RUA_Audit::parse_response('themes',str_repeat('x',4194305),200,'cURL direto')['ok']===false,'large response rejected');
test(RUA_Audit::raw_snapshot('plugins')['response']['test/test.php']==='1.2','raw DB reads stdClass');
$GLOBALS['external_cache']=true; test(RUA_Audit::raw_snapshot('plugins')['present'],'external cache hit');test(!RUA_Audit::raw_snapshot('themes')['present'],'external cache miss not DB fallback');$GLOBALS['external_cache']=false;
$GLOBALS['multisite']=true;test(RUA_Audit::raw_snapshot('plugins')['present'],'multisite DB branch');$GLOBALS['multisite']=false;
$r=RUA_Audit::run();test(count($r['types']['plugins']['rows'])===3,'full scan inventory');
test(lookup($r['types']['plugins']['rows'],'test/test.php')['status']==='mismatch','full scan suppressed update');
test(lookup($r['types']['plugins']['rows'],'private/p.php')['status']==='external','full scan private component');
test(lookup($r['types']['plugins']['rows'],'current/c.php')['status']==='current','full scan current component');
test(lookup($r['types']['themes']['rows'],'fixture-theme')['status']==='update','full scan theme update');
test($r['types']['plugins']['ui_count']['diff'],'counter discrepancy');
test(!$r['types']['plugins']['api']['independent'],'fallback transport explicitly marked');
test(count($GLOBALS['http_requests'])===2,'two fixed endpoint requests');
parse_str($GLOBALS['http_requests'][0][1]['body'],$payload);$pl=json_decode($payload['plugins'],true);test(!isset($pl['plugins']['private/p.php']),'private plugin excluded from request');
test(strpos(json_encode($r),'token=abc')===false,'package token not retained');
test(count($r['hooks']['rows'])===1,'hook inventory reflection');
test(RUA_Audit::save($r)&&RUA_Audit::load()===$r,'report persistence');
ob_start();RUA_Admin::render();$html=ob_get_clean();test(strpos($html,'Remote Update Auditor')!==false&&strpos($html,'Divergência API/painel')!==false,'dashboard renders');
test(strpos($html,'<script>')===false,'HTML payload escaped');
test(RUA_Audit::delete()&&RUA_Audit::load()===[],'report deletion');
ob_start();RUA_Admin::render();$html=ob_get_clean();test(strpos($html,'Nenhuma auditoria registrada')!==false,'empty dashboard renders');
$GLOBALS['permitted']=false;try{RUA_Admin::render();test(false,'admin denies');}catch(RuntimeException $e){test($e->getMessage()==='wp_die','non-admin render denied');}
// Administrative guards: operations must reject unauthorized requests before side effects.
function check_admin_referer($action) { throw new RuntimeException('nonce rejected: '.$action); }
foreach (['scan','export','delete'] as $action) {
    $_SERVER['REQUEST_METHOD']='POST';
    try { RUA_Admin::$action(); test(false, 'unauthorized '.$action); }
    catch (RuntimeException $e) { test($e->getMessage()==='wp_die', 'unauthorized '.$action.' rejected'); }
    $GLOBALS['permitted']=true; $_SERVER['REQUEST_METHOD']='GET';
    try { RUA_Admin::$action(); test(false,'GET '.$action); }
    catch (RuntimeException $e) { test($e->getMessage()==='wp_die','GET '.$action.' rejected'); }
    $_SERVER['REQUEST_METHOD']='POST';
    try { RUA_Admin::$action(); test(false,'nonce '.$action); }
    catch (RuntimeException $e) { test($e->getMessage()==='nonce rejected: rua_'.$action,'invalid nonce '.$action.' rejected'); }
    $GLOBALS['permitted']=false;
}
test(count($GLOBALS['http_requests'])===2,'rejected operations do not issue HTTP requests');
echo "TOTAL: $tests passed\n";
