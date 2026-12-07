<?php
define('ABSPATH',__DIR__.'/wp/');
function wp_strip_all_tags($s){return strip_tags($s);}
function wp_check_invalid_utf8($s,$strip=false){return $s;}
function wp_json_encode($s,$flags=0){return json_encode($s,$flags);}
function is_wp_error($r){return false;}
function wp_remote_retrieve_body($r){return $r['body'];}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_safe_remote_get($url,$args){
    $GLOBALS['requests'][]=array($url,$args);
    if (strpos($url,'api.github.com/repos/')===0 || strpos($url,'https://api.github.com/repos/')===0) {
        $d=array('tag_name'=>'v1.2.0','draft'=>false,'prerelease'=>false,'assets'=>array(array('name'=>'remote-update-auditor-1.2.0.zip','browser_download_url'=>'https://github.com/felipewatter/remote-update-auditor/releases/download/v1.2.0/remote-update-auditor-1.2.0.zip','digest'=>'sha256:'.str_repeat('a',64),'size'=>123)));
    } elseif (strpos($url,'https://wpscan.com/api/v3/plugins/foo')===0) {
        $d=array('foo'=>array('vulnerabilities'=>array(array('id'=>'fixture-1','title'=>'Potential fixture','fixed_in'=>'2.0','verified'=>true),array('id'=>'fixture-2','title'=>'Old fixture','fixed_in'=>'0.9'),array('id'=>'fixture-3','title'=>'Unknown fix'))));
    } else { $d=array('slug'=>'foo','version'=>'2.1'); }
    return array('code'=>200,'body'=>json_encode($d));
}
foreach (array('audit','operations','checks','reports') as $class) { require dirname(__DIR__).'/remote-update-auditor/includes/class-rua-'.$class.'.php'; }
$n=0;
function t($condition,$label){global $n;if(!$condition){throw new RuntimeException('FAIL: '.$label);}echo 'PASS: '.$label.PHP_EOL;$n++;}
function report($visible=true,$official=true,$version='1.0',$independent=true){
    $row=array('id'=>'foo/foo.php','name'=>'Foo','installed'=>$version,'source'=>'unspecified','visible_update'=>$visible,'visible'=>$visible?'2.0':'','official_update'=>$official,'official'=>$official?'2.0':'','raw_diff'=>!$visible&&$official,'status'=>$visible?'update':($official?'mismatch':'unknown'),'reason'=>'Fixture');
    return array('time'=>100,'auditor'=>'1.1.0','context'=>'manual','environment'=>array('wp'=>'6.8.3','php'=>PHP_VERSION,'constants'=>array()),'types'=>array('plugins'=>array('api'=>array('independent'=>$independent),'rows'=>array($row)),'themes'=>array('api'=>array('independent'=>true),'rows'=>array())));
}
$old=RUA_Operations::snapshot(report());
$new=RUA_Operations::snapshot(report(false));
$events=RUA_Operations::disappeared($old,$new);
t(count($events)===1 && $events[0]['risk']==='high','disappearance with independent evidence');
t(RUA_Operations::disappeared($old,RUA_Operations::snapshot(report(false,true,'2.0')))===array(),'installed version change not disappearance');
t(RUA_Operations::disappeared($old,RUA_Operations::snapshot(report(false,false)))[0]['risk']==='medium','withdrawal or inconclusive source not high');
t(RUA_Operations::row_risk(array('status'=>'mismatch','independent'=>false))==='medium','native-only discrepancy not high');
t(RUA_Operations::row_risk(array('status'=>'mismatch','independent'=>true))==='high','independent mismatch high');
t(RUA_Operations::row_risk(array('status'=>'current'))==='info','current info');
t(RUA_Operations::hook_risk(array('hook'=>'pre_site_transient_update_plugins','callback'=>'disable_manual_update'))==='review-high','callback name triage');
t(RUA_Operations::hook_risk(array('hook'=>'update_plugins_vendor.com','callback'=>'legitimate'))==='vendor','vendor dynamic hook');
t(RUA_Operations::hook_risk(array('hook'=>'admin_menu','callback'=>'anything'))==='context','menu context not flagged');
t(count(RUA_Operations::findings(report(false),$old))===2,'findings include discrepancy and disappearance');
foreach (array('../bad.php','/absolute','foo/../bar','foo//bar','foo\\bar','C:/bad','foo:stream',"foo\nbad",'') as $p) { t(!RUA_Checks::relative($p),'unsafe path rejected '.json_encode($p)); }
t(RUA_Checks::relative('assets/foo bar.js'),'valid relative path');
$manifest=RUA_Checks::manifest(array('files'=>array('foo.php'=>array('sha256'=>hash('sha256','hello'),'md5'=>md5('bad')),'assets/a.txt'=>array('md5'=>md5('a')))));
t($manifest['foo.php'][0]==='sha256' && $manifest['assets/a.txt'][0]==='md5','prefer SHA-256, support published MD5');
t(RUA_Checks::manifest(array('files'=>array('../bad'=>array('md5'=>md5('x')))))===false,'unsafe manifest rejected');
t(RUA_Checks::manifest(array('files'=>array('a'=>array('md5'=>'not-a-hash'))))===false,'invalid digest rejected');
$alternative=RUA_Checks::manifest(array('files'=>array('foo.php'=>array('sha256'=>array(hash('sha256','other'),hash('sha256','hello'))))));
t(count($alternative['foo.php'][1])===2,'multiple official hashes supported');
$api=array('ok'=>true,'updates'=>array('foo/foo.php'=>'2.0'),'no_update'=>array());
$native=array('ok'=>true,'updates'=>array(),'no_update'=>array('foo/foo.php'=>'1.0'));
t(RUA_Audit::http_disagreement('foo/foo.php',$api,$native,'unspecified'),'same payload responses differ');
t(!RUA_Audit::http_disagreement('foo/foo.php',$api,$api,'unspecified'),'matching responses');
t(!RUA_Audit::http_disagreement('foo/foo.php',$api,array('ok'=>false),'unspecified'),'failed transport is inconclusive');
t(!RUA_Audit::http_disagreement('foo/foo.php',$api,$native,'external'),'external identity excluded');
$tmp=sys_get_temp_dir().'/rua-test-'.bin2hex(random_bytes(8));mkdir($tmp);mkdir($tmp.'/assets');
try {
    file_put_contents($tmp.'/foo.php','hello');file_put_contents($tmp.'/assets/a.txt','a');
    $root=realpath($tmp);
    $r=RUA_Checks::compare_files($root,$manifest);
    t($r['status']==='match'&&$r['checked']===2,'exact version files match');
    $alt_result=RUA_Checks::compare_files($root,array_merge($manifest,$alternative));
    t($alt_result['status']==='match','one of multiple official hashes matches');
    file_put_contents($tmp.'/foo.php','changed');unlink($tmp.'/assets/a.txt');file_put_contents($tmp.'/extra.php','extra');
    $r=RUA_Checks::compare_files($root,$manifest);
    t($r['status']==='different'&&$r['differences']===3,'modified missing and extra detected');
    if (function_exists('symlink') && @symlink($tmp.'/foo.php',$tmp.'/assets/a.txt')) {
        $r=RUA_Checks::compare_files($root,$manifest);
        t($r['status']==='different'&&strpos(implode(' ',$r['issues']),'link')!==false,'symlink rejected');
        unlink($tmp.'/assets/a.txt');
    }
} finally { foreach(array($tmp.'/foo.php',$tmp.'/extra.php',$tmp.'/assets/a.txt') as $file){if(is_file($file)||is_link($file)){unlink($file);}} rmdir($tmp.'/assets');rmdir($tmp); }
$row=array('type'=>'plugins','id'=>'foo/foo.php','source'=>'unspecified','installed'=>'1.0','official'=>'1.0');
t(RUA_Checks::slug($row)==='foo','local slug');
t(RUA_Checks::slug(array('type'=>'plugins','id'=>'../evil'))==='','invalid slug');
t(RUA_Checks::catalog($row)['newer'],'catalog candidate version comparison');
t(RUA_Checks::catalog(array_merge($row,array('source'=>'external')))['status']==='unsupported','external catalog not inferred');
t(RUA_Checks::wpscan($row)['status']==='disabled','no token fail closed');
define('RUA_WPSCAN_TOKEN','fixture-token-only');
$r=RUA_Checks::wpscan($row);
t($r['status']==='consulted' && count($r['candidates'])===2,'WPScan potential candidates and unknown fixes');
t(strpos(json_encode($r),'fixture-token-only')===false,'WPScan token excluded from result');
$r=RUA_Checks::github();
t($r['status']==='verified_metadata'&&$r['update_available']&&$r['sha256']===str_repeat('a',64),'GitHub expected asset and digest');
t(RUA_Reports::csv_cell('=1+1')==="'=1+1",'CSV formula neutralized');
t(RUA_Reports::csv_cell('  @SUM(A1)')==="'  @SUM(A1)",'CSV leading whitespace neutralized');
t(RUA_Reports::csv_cell('normal')==='normal','CSV ordinary value preserved');
$stream=fopen('php://temp','w+'); RUA_Reports::csv($stream,array(array('=1','a;b','quote"')));rewind($stream);$csv=stream_get_contents($stream);fclose($stream);
t(substr($csv,0,3)==="\xEF\xBB\xBF"&&strpos($csv,"'=1")!==false,'CSV UTF8 and escaped content');
$pdf=RUA_Reports::pdf(array_merge(array('literal (test) \\ path'),array_fill(0,60,'line')));
t(substr($pdf,0,8)==='%PDF-1.4'&&strpos($pdf,'/Count 2')!==false,'PDF multipage structure');
t(strpos($pdf,'literal \(test\) \\\\ path')!==false,'PDF literal escaping');
preg_match('/startxref\n(\d+)\n%%EOF/',$pdf,$m);
t(substr($pdf,(int)$m[1],4)==='xref','PDF xref offset');
$records=RUA_Reports::records(report(false),array($old),array('plugins:foo'=>array('status'=>'different','version'=>'1.0','time'=>100,'checked'=>1,'issues'=>array('fixture'))));
t(count($records)>=5&&strpos(json_encode($records),'fixture-token-only')===false,'reports include inventory, findings, history, integrity; no WPScan');
echo "TOTAL: $n operations assertions passed\n";
