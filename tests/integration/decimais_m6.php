<?php
declare(strict_types=1);
require __DIR__.'/../support/memoria_m6.php';
use Cogran\Services\{ImportacaoService,ImportacaoLinhaService,ArquivoImportacaoStore,PlanilhaService,ModeloImportacao};
$checks=0;$dir=realpath(sys_get_temp_dir()).'/cogran-m6-decimais-'.bin2hex(random_bytes(16));mkdir($dir,0700);
$check=static function(bool $ok,string $why)use(&$checks):void{if(!$ok)throw new RuntimeException($why);$checks++;};
$limits=require dirname(__DIR__,2).'/config/importacoes.php';$sheet=new PlanilhaService($limits);$key=bin2hex(random_bytes(32));
try{
    foreach(['CSV','XLSX'] as $format){
        [$p,,$policy]=memoriaM6();$code=$p->query('SELECT codigo FROM insumo WHERE id=1')->fetchColumn();
        $model=ModeloImportacao::get('MOVIMENTACAO');$row=$model['exemplo'];
        // Somente referências sintéticas substituem os placeholders; quantidade permanece a do modelo.
        $row[1]=$code;$row[4]=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i');$row[5]='DECIMAL-SINTETICO-'.$format;
        $file=$dir.'/modelo.'.strtolower($format);file_put_contents($file,$sheet->write($format,['Dados'=>[$model['colunas'],$row]]));
        $s=new ImportacaoService($p,$policy,new ArquivoImportacaoStore($dir,$limits),$limits);
        $f=$s->preview(1,'MOVIMENTACAO',$file,basename($file),$key);
        $check($f['resultado']['erros']===[],'Modelo gerado deve produzir prévia válida '.$format);
        $id=$s->confirm(1,$f['ticket'],$key,['confirmar'=>'1']);$d=$s->detail(1,$id);
        $check($d['importacao']['situacao']==='CONFIRMADA'&&count($d['movimentos'])===1,'Confirmação do modelo '.$format);
        $check($d['movimentos'][0]['quantidade']==='1.0000','Quantidade exata persistida '.$format);
        $p->exec('UPDATE unidade_medida SET casas_decimais=4 WHERE id=(SELECT unidade_medida_id FROM insumo WHERE id=1)');
        $line=new ImportacaoLinhaService($p,$policy);$book=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
        foreach(['1,00'=>'1.00','1.00'=>'1.00','0,0001'=>'0.0001','0.0001'=>'0.0001','1,234'=>'1.234','1.234'=>'1.234','12345678901,2345'=>'12345678901.2345'] as $raw=>$expected){
            $r=$row;$r[3]=$raw;$r[5]='VALIDO-'.str_replace([',','.'],'-',$raw);
            file_put_contents($file,$sheet->write($format,['Dados'=>[$model['colunas'],$r]]));
            $out=$line->prepare(1,'MOVIMENTACAO',$sheet->read($file,$format),$key);
            $check($out['erros']===[]&&$out['operacoes'][0]['input']['quantidade']===$expected,'Decimal preservado '.$raw.'/'.$format);
        }
        foreach(['1.234,56','1,234.56','1.234.567','1,234,567','1 000','1e3','NaN','-1','1,00001','100000000000'] as $raw){
            $r=$row;$r[3]=$raw;$out=$line->prepare(1,'MOVIMENTACAO',[$model['colunas'],$r],$key);
            $check(count($out['erros'])===1&&$out['erros'][0]['coluna']==='quantidade','Recusa sem heurística '.$raw.'/'.$format);
        }
        $p->exec('UPDATE unidade_medida SET casas_decimais=2 WHERE id=(SELECT unidade_medida_id FROM insumo WHERE id=1)');
        $r=$row;$r[3]='1,234';$out=$line->prepare(1,'MOVIMENTACAO',[$model['colunas'],$r],$key);
        $check(count($out['erros'])===1,'Precisão da unidade continua obrigatória '.$format);
        $r=$row;$r[3]='1,25';$r[5]='CUSTO-'.$format;$r[9]='12,3456';$out=$line->prepare(1,'MOVIMENTACAO',[$model['colunas'],$r],$key);
        $check($out['erros']===[]&&$out['operacoes'][0]['input']['custo_unitario']==='12.3456','Custo exato '.$format);
        $check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$book,'Prévias válidas/inválidas não alteram livro '.$format);
        $a=$row;$a[3]='1,00';$a[5]='DUPLICIDADE-DECIMAL';$b=$a;$b[3]='1.00';
        $out=$line->prepare(1,'MOVIMENTACAO',[$model['colunas'],$a,$b],$key);
        $check(count($out['erros'])===1&&$out['erros'][0]['coluna']==='duplicidade','Separadores diferentes não contornam duplicidade '.$format);
        $b=$row;$b[3]='1.234,56';$b[5]='AMBIGUO';
        file_put_contents($file,$sheet->write($format,['Dados'=>[$model['colunas'],$a,$b]]));
        $bad=$s->preview(1,'MOVIMENTACAO',$file,basename($file),$key);$refused=false;
        try{$s->confirm(1,$bad['ticket'],$key,['confirmar'=>'1']);}catch(InvalidArgumentException $e){$refused=true;}
        $check($refused&&$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$book,'Arquivo com decimal ambíguo não importa parte válida '.$format);
        $p->exec('UPDATE unidade_medida SET casas_decimais=4 WHERE id=(SELECT unidade_medida_id FROM insumo WHERE id=1)');
        $r=$row;$r[3]='0,0001';$r[5]='PRECISAO-QUATRO-'.$format;
        file_put_contents($file,$sheet->write($format,['Dados'=>[$model['colunas'],$r]]));
        $f=$s->preview(1,'MOVIMENTACAO',$file,basename($file),$key);$id=$s->confirm(1,$f['ticket'],$key,['confirmar'=>'1']);
        $d=$s->detail(1,$id);$check($d['importacao']['situacao']==='CONFIRMADA'&&$d['movimentos'][0]['quantidade']==='0.0001','Quatro casas persistidas sem arredondar '.$format);
        if($format==='CSV'){
            $r[3]='1,25';$r[5]='CSV-DELIMITADOR-VIRGULA';$stream=fopen($file,'wb');fputcsv($stream,$model['colunas'],',');fputcsv($stream,$r,',');fclose($stream);
            $out=$line->prepare(1,'MOVIMENTACAO',$sheet->read($file,'CSV'),$key);
            $check($out['erros']===[]&&$out['operacoes'][0]['input']['quantidade']==='1.25','CSV com delimitador vírgula e decimal entre aspas');
        }
        $iv=new \Cogran\Services\InventarioService($p,$policy);$inventory=$iv->open(1,m4OpenInput($iv,1,$key),$key);
        foreach(['CONTAGEM','CONSUMO_EFETIVO'] as $type){
            $other=ModeloImportacao::get($type);$values=$other['exemplo'];
            if($type==='CONTAGEM'){$values[1]=(string)$inventory;$values[2]=$code;$values[3]='1,25';}
            else{$values[1]=$code;$values[2]=$values[3]=substr($row[4],0,10);$values[5]='1,25';}
            file_put_contents($file,$sheet->write($format,['Dados'=>[$other['colunas'],$values]]));
            $f=$s->preview(1,$type,$file,basename($file),$key);
            $check($f['resultado']['erros']===[],'Vírgula na prévia '.$type.'/'.$format);
            $id=$s->confirm(1,$f['ticket'],$key,['confirmar'=>'1']);$d=$s->detail(1,$id);
            $check($d['importacao']['situacao']==='CONFIRMADA','Vírgula confirmada '.$type.'/'.$format);
        }
    }
    echo "M6 decimais: $checks verificações aprovadas em SQLite isolado.\n";
}finally{
    $p=null;
    if(strcasecmp(dirname($dir),(string)realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m6-decimais-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('TEMP inesperado');
    foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('Arquivo TEMP inesperado');unlink($file);}rmdir($dir);
}
