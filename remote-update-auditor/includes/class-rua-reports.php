<?php
if (!defined('ABSPATH')) { exit; }

/** Local exports. No vulnerability-provider data or executable PDF features. */
final class RUA_Reports {
    public static function records($report,$history,$integrity) {
        $out=array(array('Categoria','Componente','Instalado','API','Cache bruto','Visível','Estado','Prioridade','Evidência','Data UTC'));
        $date=gmdate('Y-m-d H:i:s',(int)($report['time']??0));
        foreach (RUA_Operations::flatten($report) as $id=>$r) {
            $out[]=array('Inventário',$id,$r['installed']??'',$r['official']??'',$r['raw']??'',$r['visible']??'',$r['status']??'',$r['risk'],$r['reason']??'',$date);
        }
        foreach ($report['findings']??RUA_Operations::findings($report) as $f) { $out[]=array('Achado',$f['id'],'','','','','',$f['risk'],$f['reason'],$date); }
        foreach ($history as $h) {
            $out[]=array('Histórico','', '', '', '', '',$h['context']??'','',count($h['rows']??array()).' componentes; '.(!empty($h['truncated'])?'inventário truncado':'inventário registrado'),gmdate('Y-m-d H:i:s',(int)($h['time']??0)));
            foreach ($h['findings']??array() as $f) { $out[]=array('Achado histórico',$f['id']??'','','','','','',$f['risk']??'',$f['reason']??'',gmdate('Y-m-d H:i:s',(int)($h['time']??0))); }
        }
        foreach ($integrity as $id=>$i) {
            $out[]=array('Integridade',$id,$i['version']??'','','','',$i['status']??'','',($i['checked']??0).' arquivos verificados; '.implode('; ',$i['issues']??array()),gmdate('Y-m-d H:i:s',(int)($i['time']??0)));
        }
        return $out;
    }
    /** Spreadsheet formula injection mitigation; always quote using fputcsv. */
    public static function csv_cell($cell) {
        $s=str_replace(array("\r","\n","\0"),' ',(string)$cell);
        if (preg_match('/^[\s\x{FEFF}]*[=+\-@]/u',$s) || preg_match('/^[\t\r\n]/',$s)) { $s="'".$s; }
        return $s;
    }
    public static function csv($stream,$records) {
        fwrite($stream,"\xEF\xBB\xBF");
        foreach ($records as $row) { fputcsv($stream,array_map(array(__CLASS__,'csv_cell'),$row),';','"',''); }
    }
    private static function ascii($s) {
        // Built-in Helvetica/WinAnsi; transliterate when available and strip control bytes.
        $s=(string)$s;
        $clean=function_exists('iconv')?@iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s):false;
        if ($clean===false) { $clean=preg_replace('/[^\x20-\x7e]/','?',$s); }
        return preg_replace('/[\x00-\x1f\x7f]/',' ',$clean);
    }
    private static function pdf_text($s) {
        return str_replace(array('\\','(',')'),array('\\\\','\\(','\\)'),self::ascii($s));
    }
    public static function lines($report,$history,$integrity) {
        $lines=array('REMOTE UPDATE AUDITOR | RELATORIO TECNICO',
            'Gerado em UTC: '.gmdate('Y-m-d H:i:s').' | Auditoria: '.gmdate('Y-m-d H:i:s',(int)($report['time']??0)),
            'WordPress '.($report['environment']['wp']??'?').' | PHP '.($report['environment']['php']??'?').' | Auditor '.($report['auditor']??'?'),
            'Uso interno. Divergencias nao comprovam comprometimento. WPScan nao armazenado.',
            'Este relatorio reflete o ultimo inventario e resultados historicos; nao e uma certificacao.',
            '', 'INVENTARIO, ACHADOS, HISTORICO E INTEGRIDADE');
        $records=self::records($report,$history,$integrity);
        foreach (array_slice($records,1,3000) as $row) {
            $line=$row[0].' | '.$row[1].' | instalado: '.$row[2].' | API: '.$row[3].' | bruto: '.$row[4].' | visivel: '.$row[5].' | '.$row[6].' | '.$row[7].' | '.$row[9];
            foreach (explode("\n",wordwrap(self::ascii($line),88,"\n",true)) as $part) { $lines[]=$part; }
            $e=self::ascii(substr((string)$row[8],0,2000));
            if ($e!=='') { foreach (explode("\n",wordwrap($e,88,"\n",true)) as $part) { $lines[]='  '.$part; } }
        }
        if (count($records)>3001) { $lines[]='Limite de registros atingido; consulte CSV/JSON e painel.'; }
        if (count($lines)>12000) { $lines=array_slice($lines,0,11999); $lines[]='Limite de linhas atingido; consulte CSV/JSON e painel.'; }
        return $lines;
    }
    /** Small PDF 1.4 serializer using literal text only, explicit xref offsets. */
    public static function pdf($lines) {
        $pages=array_chunk($lines?:array('Sem registros'),49);
        $objects=array(1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>');
        $kids=array();$n=4;
        foreach ($pages as $index=>$page) {
            $page_id=$n++;$stream_id=$n++;$kids[]=$page_id.' 0 R';
            $content="0.09 0.17 0.26 rg\n0 785 595 57 re f\n1 1 1 rg\nBT /F1 17 Tf 40 808 Td (REMOTE UPDATE AUDITOR) Tj ET\n";
            $content.="0.10 0.14 0.19 rg\nBT /F1 9 Tf 40 760 Td 14 TL\n";
            foreach ($page as $line) {
                // lines() already uses Windows-1252; do not transcode twice.
                $escaped=str_replace(array('\\','(',')',"\r","\n","\0"),array('\\\\','\\(','\\)',' ',' ',' '),(string)$line);
                $content.='('.$escaped.") Tj T*\n";
            }
            $content.="ET\nBT /F1 9 Tf 40 34 Td (Uso interno - pagina ".($index+1).' / '.count($pages).") Tj ET\n";
            $objects[$page_id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$stream_id.' 0 R >>';
            $objects[$stream_id]='<< /Length '.strlen($content)." >>\nstream\n".$content."endstream";
        }
        $objects[2]='<< /Type /Pages /Count '.count($pages).' /Kids ['.implode(' ',$kids).'] >>';
        ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=array(0);
        foreach ($objects as $id=>$obj) { $offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$obj."\nendobj\n"; }
        $xref=strlen($pdf);
        $pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
        for ($i=1;$i<count($offsets);$i++) { $pdf.=sprintf("%010d 00000 n \n",$offsets[$i]); }
        return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
    public static function download($format,$report,$history,$integrity) {
        nocache_headers();header('X-Content-Type-Options: nosniff');
        $filename='remote-update-audit-'.gmdate('Ymd-His',(int)$report['time']).'.'.$format;
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        if ($format==='csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            $stream=fopen('php://output','wb'); self::csv($stream,self::records($report,$history,$integrity));fclose($stream);
        } else {
            header('Content-Type: application/pdf');
            echo self::pdf(self::lines($report,$history,$integrity));
        }
        exit;
    }
}
