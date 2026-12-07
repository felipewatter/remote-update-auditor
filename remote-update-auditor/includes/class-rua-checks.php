<?php
if (!defined('ABSPATH')) { exit; }

/** Read-only evidence collection. All remote origins are fixed, not user-supplied. */
final class RUA_Checks {
    const MAX_FILES = 5000;
    const MAX_FILE = 16777216;
    const MAX_BYTES = 134217728;
    const MAX_ZIP = 33554432;
    const GITHUB = 'https://api.github.com/repos/felipewatter/remote-update-auditor/releases/latest';

    public static function slug($row) {
        $id=$row['id']??'';
        $type=$row['type']??'';
        if (!is_string($id) || !in_array($type,array('plugins','themes'),true)) { return ''; }
        $slug=$type==='plugins' ? (strpos($id,'/')!==false ? explode('/',$id,2)[0] : '') : $id;
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D',$slug) ? $slug : '';
    }
    private static function get($url,$limit=2097152,$headers=array(),$extra=array()) {
        // The URL is constructed only by the fixed-origin callers below.
        $args=array_merge(array('timeout'=>8,'redirection'=>0,'sslverify'=>true,'reject_unsafe_urls'=>true,'limit_response_size'=>$limit+1,'headers'=>$headers,'user-agent'=>'Remote-Update-Auditor/'.RUA_Audit::VERSION),$extra);
        $res=wp_safe_remote_get($url,$args);
        if (is_wp_error($res)) { return array('code'=>0,'body'=>'','response'=>null); }
        $body=wp_remote_retrieve_body($res);
        return array('code'=>(int)wp_remote_retrieve_response_code($res),'body'=>is_string($body)&&strlen($body)<=$limit?$body:'','response'=>$res);
    }
    private static function json($url,$headers=array()) {
        $r=self::get($url,2097152,$headers);
        $data=$r['code']===200 ? json_decode($r['body'],true,64) : null;
        return array('http'=>$r['code'],'data'=>is_array($data)?$data:null);
    }
    public static function catalog($row) {
        $slug=self::slug($row);
        if (!$slug || ($row['source']??'')==='external') { return array('status'=>'unsupported','message'=>'Identidade pública não confirmada ou Update URI privado.'); }
        $type=$row['type']; $action=$type==='plugins'?'plugin_information':'theme_information';
        $url='https://api.wordpress.org/'.$type.'/info/1.2/?'.http_build_query(array('action'=>$action,'request'=>array('slug'=>$slug,'fields'=>array('sections'=>false,'versions'=>false,'ratings'=>false,'banners'=>false,'icons'=>false))),'','&',PHP_QUERY_RFC3986);
        $r=self::json($url);
        $d=$r['data'];
        if (!$d || ($d['slug']??'')!==$slug || !is_string($d['version']??null)) { return array('status'=>'unconfirmed','http'=>$r['http'],'message'=>'Sem correspondência conclusiva no catálogo.'); }
        return array('status'=>'catalog_candidate','slug'=>$slug,'installed'=>$row['installed'],'catalog_version'=>RUA_Audit::str($d['version'],100),'newer'=>RUA_Audit::newer($d['version'],$row['installed']),'message'=>'Correspondência por slug, não prova de identidade; confirme o pacote e requisitos antes de atualizar.');
    }
    public static function wpscan($row) {
        // Opt-in, per-component, no cache, no persistent vulnerability data.
        if (!defined('RUA_WPSCAN_TOKEN') || !is_string(RUA_WPSCAN_TOKEN) || !preg_match('/^[A-Za-z0-9._~-]{8,256}$/D',RUA_WPSCAN_TOKEN)) {
            return array('status'=>'disabled','message'=>'Configure RUA_WPSCAN_TOKEN no wp-config.php e confirme as condições do seu plano WPScan.');
        }
        $slug=self::slug($row);
        if (!$slug) { return array('status'=>'unsupported','message'=>'Slug local não suportado.'); }
        $r=self::json('https://wpscan.com/api/v3/'.$row['type'].'/'.rawurlencode($slug),array('Authorization'=>'Token token='.RUA_WPSCAN_TOKEN,'Accept'=>'application/json'));
        $d=$r['data'];
        if (!$d || !isset($d[$slug]['vulnerabilities']) || !is_array($d[$slug]['vulnerabilities'])) {
            return array('status'=>'unconfirmed','http'=>$r['http'],'message'=>'Consulta não concluída, sem correspondência ou limite do plano atingido. Não significa ausência de vulnerabilidades.');
        }
        $out=array();
        foreach (array_slice($d[$slug]['vulnerabilities'],0,200) as $v) {
            if (!is_array($v)) { continue; }
            $fixed=RUA_Audit::str($v['fixed_in']??'',100);
            if ($fixed!=='' && !RUA_Audit::newer($fixed,$row['installed'])) { continue; }
            $out[]=array('title'=>RUA_Audit::str($v['title']??'',300),'id'=>RUA_Audit::str($v['id']??'',100),'fixed_in'=>$fixed,'verified'=>!empty($v['verified']),'applicability'=>$fixed!==''?'possibly_affected':'unknown');
        }
        return array('status'=>'consulted','slug'=>$slug,'installed'=>$row['installed'],'candidates'=>$out,'truncated'=>count($d[$slug]['vulnerabilities'])>200,'message'=>'Possíveis ocorrências por slug e versão de correção; versões introduzidas/condições específicas podem não estar refletidas. Sem resultados não garante segurança. Não armazenado.');
    }
    /** Reject absolute paths, traversal, control chars, ambiguous separators and Windows streams. */
    public static function relative($path) {
        if (!is_string($path) || $path==='' || strlen($path)>500 || preg_match('/[\x00-\x1f\x7f\\\\:]/',$path) || $path[0]==='/') { return false; }
        foreach (explode('/',$path) as $p) { if ($p==='' || $p==='.' || $p==='..') { return false; } }
        return true;
    }
    private static function root($row) {
        $slug=self::slug($row);
        if (!$slug) { return false; }
        $path=$row['type']==='plugins' ? WP_PLUGIN_DIR.'/'.$slug : get_theme_root($slug).'/'.$slug;
        if (is_link($path) || !is_dir($path)) { return false; }
        $real=realpath($path);
        return is_string($real) ? $real : false;
    }
    /** Verify containment and do not follow symlinked file/directory entries. */
    private static function contained($root,$name) {
        if (!self::relative($name)) { return false; }
        $path=$root;
        foreach (explode('/',$name) as $part) {
            $path.=DIRECTORY_SEPARATOR.$part;
            if (is_link($path)) { return false; }
        }
        $real=realpath($path);
        return $real!==false && strpos($real,$root.DIRECTORY_SEPARATOR)===0 && is_file($real) ? $real : false;
    }
    private static function add_issue(&$issues,$message) {
        if (count($issues)<100) { $issues[]=RUA_Audit::str($message,550); }
    }
    public static function manifest($data) {
        if (!is_array($data) || !isset($data['files']) || !is_array($data['files']) || !$data['files'] || count($data['files'])>self::MAX_FILES) { return false; }
        $out=array();
        foreach ($data['files'] as $path=>$hashes) {
            if (!self::relative($path) || !is_array($hashes)) { return false; }
            // WordPress.org may publish alternative checksums for the same path.
            $selected=null;
            foreach (array('sha256'=>64,'md5'=>32) as $algorithm=>$length) {
                if (!array_key_exists($algorithm,$hashes)) { continue; }
                $values=(array)$hashes[$algorithm];
                if (!$values || count($values)>10) { return false; }
                foreach ($values as &$hash) {
                    if (!is_string($hash)||strlen($hash)!==$length||!ctype_xdigit($hash)) { return false; }
                    $hash=strtolower($hash);
                }
                unset($hash);
                $selected=array($algorithm,array_values(array_unique($values))); break;
            }
            if ($selected===null) { return false; }
            $out[$path]=$selected;
        }
        return $out;
    }
    private static function temp_download($url,$limit,$allow_github=false) {
        require_once ABSPATH.'wp-admin/includes/file.php';
        $tmp=wp_tempnam('rua-evidence');
        if (!$tmp) { throw new RuntimeException('temporary file unavailable'); }
        $ok=false;
        try {
            for ($i=0;$i<4;$i++) {
                $r=self::get($url,$limit,array('Accept'=>'application/octet-stream'),array('stream'=>true,'filename'=>$tmp,'timeout'=>15));
                if ($r['code']===200 && is_file($tmp)) {
                    clearstatcache(true,$tmp);
                    $size=filesize($tmp);
                    if ($size===false || $size<=0 || $size>$limit) { throw new RuntimeException('size'); }
                    $ok=true; return $tmp;
                }
                if (!$allow_github || !in_array($r['code'],array(301,302,303,307,308),true) || !$r['response']) { throw new RuntimeException('download'); }
                $next=wp_remote_retrieve_header($r['response'],'location');
                $p=is_string($next)?parse_url($next):false;
                if (!is_array($p)||($p['scheme']??'')!=='https'||!in_array(strtolower($p['host']??''),array('github.com','release-assets.githubusercontent.com','objects.githubusercontent.com'),true)||isset($p['user'])||isset($p['pass'])||isset($p['port'])) { throw new RuntimeException('redirect rejected'); }
                $url=$next;
            }
            throw new RuntimeException('redirect limit');
        } finally { if (!$ok && is_file($tmp)) { @unlink($tmp); } }
    }
    private static function theme_manifest($slug,$version) {
        if (!class_exists('ZipArchive')) { throw new RuntimeException('ZipArchive unavailable'); }
        $tmp=self::temp_download('https://downloads.wordpress.org/theme/'.rawurlencode($slug).'.'.rawurlencode($version).'.zip',self::MAX_ZIP);
        $zip=new ZipArchive(); $opened=false;
        try {
            if ($zip->open($tmp,ZipArchive::RDONLY)!==true) { throw new RuntimeException('invalid zip'); }
            $opened=true;
            if ($zip->numFiles<1 || $zip->numFiles>self::MAX_FILES*2) { throw new RuntimeException('archive entry limit'); }
            $prefix=$slug.'/'; $total=0; $out=array();
            for ($i=0;$i<$zip->numFiles;$i++) {
                $st=$zip->statIndex($i);
                if (!$st || !is_string($st['name']??null) || strpos($st['name'],$prefix)!==0) { throw new RuntimeException('unexpected archive path'); }
                $name=substr($st['name'],strlen($prefix));
                if ($name==='' || substr($name,-1)==='/') { if ($name!==''&&!self::relative(rtrim($name,'/'))) { throw new RuntimeException('archive path'); } continue; }
                if (!self::relative($name)||isset($out[$name])) { throw new RuntimeException('unsafe or duplicate archive path'); }
                $size=(int)$st['size']; $total+=$size;
                if ($size<0 || $size>self::MAX_FILE || $total>self::MAX_BYTES || count($out)>=self::MAX_FILES) { throw new RuntimeException('archive expanded limit'); }
                $opsys=0; $attrs=0;
                if ($zip->getExternalAttributesIndex($i,$opsys,$attrs) && (($attrs>>16)&0170000)===0120000) { throw new RuntimeException('archive symlink'); }
                $stream=$zip->getStream($st['name']);
                if (!$stream) { throw new RuntimeException('archive stream'); }
                $ctx=hash_init('sha256');
                $read=hash_update_stream($ctx,$stream,$size+1);
                fclose($stream);
                if ($read!==$size) { throw new RuntimeException('archive stream size'); }
                $out[$name]=array('sha256',hash_final($ctx));
            }
            if (!$out || !isset($out['style.css'])) { throw new RuntimeException('unexpected theme package'); }
            return $out;
        } finally { if ($opened) { $zip->close(); } @unlink($tmp); }
    }
    public static function compare_files($root,$manifest) {
        $issues=array(); $checked=0; $different=0; $total=0; $limited=false; $algorithms=array();
        foreach ($manifest as $name=>$digest) {
            $file=self::contained($root,$name);
            if (!$file) { $different++; self::add_issue($issues,'Ausente, link ou caminho inválido: '.$name); continue; }
            $size=filesize($file);
            if ($size===false || $size>self::MAX_FILE || $total+$size>self::MAX_BYTES) { $limited=true; self::add_issue($issues,'Limite de leitura: '.$name); continue; }
            $total+=$size; $algorithms[$digest[0]]=true;
            $actual=@hash_file($digest[0],$file);
            if (!is_string($actual)) { $limited=true; self::add_issue($issues,'Não foi possível ler: '.$name); continue; }
            $checked++;
            $match=false; foreach ((array)$digest[1] as $expected) { if (hash_equals($expected,$actual)) { $match=true; break; } }
            if (!$match) { $different++; self::add_issue($issues,'Modificado: '.$name); }
        }
        // Also detect unexpected files; never follow symlinks.
        $count=0;
        try {
            $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
            $it->setMaxDepth(30);
            foreach ($it as $file) {
                if (++$count>self::MAX_FILES*2) { $limited=true; break; }
                $name=str_replace(DIRECTORY_SEPARATOR,'/',substr($file->getPathname(),strlen($root)+1));
                if ($file->isLink()) { if (!isset($manifest[$name])) { $different++; self::add_issue($issues,'Link inesperado: '.$name); } continue; }
                if ($file->isDir()) { if ($it->getDepth()>=30) { $limited=true; } continue; }
                if (!isset($manifest[$name])) { $different++; self::add_issue($issues,'Arquivo adicional: '.$name); }
            }
        } catch (Throwable $e) { $limited=true; self::add_issue($issues,'Inventário local incompleto.'); }
        return array('status'=>$different?'different':($limited?'incomplete':'match'),'checked'=>$checked,'expected'=>count($manifest),'differences'=>$different,'incomplete'=>$limited,'algorithms'=>array_keys($algorithms),'issues'=>$issues);
    }
    public static function integrity($row) {
        $result=array('time'=>time(),'version'=>$row['installed']??'','status'=>'unsupported','checked'=>0,'issues'=>array());
        $slug=self::slug($row); $version=$row['installed']??'';
        if (!$slug || empty($row['official']) || ($row['source']??'')==='external' || !is_string($version) || !preg_match('/^[0-9][A-Za-z0-9._-]{0,49}$/D',$version)) {
            $result['issues'][]='Identidade pública ou versão exata não confirmada; verifique o fornecedor.'; return $result;
        }
        $root=self::root($row);
        if (!$root) { $result['issues'][]='Diretório local não suportado ou link simbólico.'; return $result; }
        try {
            if ($row['type']==='plugins') {
                $r=self::json('https://downloads.wordpress.org/plugin-checksums/'.rawurlencode($slug).'/'.rawurlencode($version).'.json');
                $manifest=self::manifest($r['data']);
                if (!$manifest) { throw new RuntimeException('manifest'); }
                $result['reference']='WordPress.org plugin checksums';
            } else {
                $manifest=self::theme_manifest($slug,$version);
                $result['reference']='WordPress.org theme ZIP (SHA-256 local)';
            }
            return array_merge($result,self::compare_files($root,$manifest));
        } catch (Throwable $e) {
            $result['status']='unavailable'; $result['issues'][]='Referência oficial inacessível, formato inválido ou limite de recursos atingido.'; return $result;
        }
    }
    /** Bounded lexical inspection, no evaluation and no code excerpt retained. */
    public static function hints($hook) {
        $roots=array('plugin'=>defined('WP_PLUGIN_DIR')?WP_PLUGIN_DIR:'','MU-plugin'=>defined('WPMU_PLUGIN_DIR')?WPMU_PLUGIN_DIR:'','tema/conteúdo'=>defined('WP_CONTENT_DIR')?WP_CONTENT_DIR:'');
        $root=$roots[$hook['origin']??'']??''; $relative=$hook['file']??'';
        if (!$root || !self::relative($relative) || !preg_match('/\.php$/iD',$relative)) { return array('origem não inspecionada'); }
        $root=realpath($root); $file=$root?self::contained($root,$relative):false;
        if (!$file || !is_readable($file) || filesize($file)>524288) { return array('arquivo indisponível ou acima do limite'); }
        $lines=@file($file);
        if (!is_array($lines)) { return array('leitura indisponível'); }
        $start=max(0,(int)($hook['line']??1)-1);
        $snippet=implode('',array_slice($lines,$start,45));
        $tokens=token_get_all('<?php '.$snippet); $lex='';
        foreach ($tokens as $t) { if (is_array($t) && in_array($t[0],array(T_COMMENT,T_DOC_COMMENT),true)) { continue; } $lex.=is_array($t)?$t[1]:$t; }
        $out=array();
        foreach (array('unset ou remoção de filtros'=>'/\b(?:unset|remove_filter|remove_all_filters)\s*\(/i','retorno false/array vazio'=>'/\breturn\s+(?:false|array\s*\(\s*\)|\[\s*\])/i','referência a updates/transientes'=>'/update_(?:plugins|themes)|site_transient|no_update|new_version/i','interceptação HTTP'=>'/pre_http_request|wp_remote_(?:get|post)|api\.wordpress\.org/i','possível regra de licença'=>'/licen[cs]e|activation|subscription/i') as $label=>$pattern) {
            if (preg_match($pattern,$lex)) { $out[]=$label; }
        }
        return $out?:array('sem indício lexical na janela');
    }
    public static function github() {
        $r=self::json(self::GITHUB,array('Accept'=>'application/vnd.github+json'));
        $d=$r['data']; $tag=$d['tag_name']??'';
        if (!$d || !is_string($tag)||!preg_match('/^v\d+\.\d+\.\d+$/D',$tag)||!empty($d['draft'])||!empty($d['prerelease'])) { return array('status'=>'unconfirmed','http'=>$r['http']); }
        $version=substr($tag,1); $name='remote-update-auditor-'.$version.'.zip';
        $url='https://github.com/felipewatter/remote-update-auditor/releases/download/'.$tag.'/'.$name;
        foreach ($d['assets']??array() as $asset) {
            $digest=$asset['digest']??'';
            if (($asset['name']??'')===$name && ($asset['browser_download_url']??'')===$url && is_string($digest)&&preg_match('/^sha256:([a-f0-9]{64})$/D',$digest,$m) && (int)($asset['size']??0)>0 && (int)$asset['size']<=self::MAX_ZIP) {
                return array('status'=>'verified_metadata','installed'=>RUA_Audit::VERSION,'version'=>$version,'update_available'=>RUA_Audit::newer($version,RUA_Audit::VERSION),'name'=>$name,'url'=>$url,'sha256'=>$m[1],'size'=>(int)$asset['size'],'message'=>'Digest fornecido pelo GitHub, não uma assinatura independente.');
            }
        }
        return array('status'=>'unconfirmed','version'=>$version,'message'=>'Asset ou SHA-256 ausente/inválido. Download verificado indisponível.');
    }
    public static function github_download() {
        $release=self::github();
        if (($release['status']??'')!=='verified_metadata' || RUA_Audit::newer(RUA_Audit::VERSION,$release['version'])) { throw new RuntimeException('release metadata'); }
        $tmp=self::temp_download($release['url'],self::MAX_ZIP,true);
        try {
            if (filesize($tmp)!==$release['size'] || !hash_equals($release['sha256'],(string)hash_file('sha256',$tmp))) { throw new RuntimeException('digest mismatch'); }
            nocache_headers();
            header('Content-Type: application/zip'); header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="'.$release['name'].'"');
            header('Content-Length: '.$release['size']);
            readfile($tmp);
        } finally { @unlink($tmp); }
        exit;
    }
}
