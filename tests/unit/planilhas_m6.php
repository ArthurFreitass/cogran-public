<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Services\{PlanilhaService,ModeloImportacao};
$limits=require dirname(__DIR__,2).'/config/importacoes.php';$s=new PlanilhaService($limits);$checks=0;
$check=static function(bool $ok,string $why)use(&$checks):void{if(!$ok)throw new RuntimeException($why);$checks++;};
$reject=static function(callable $f)use($check):void{try{$f();}catch(InvalidArgumentException $e){$check(true,'Recusado');return;}throw new RuntimeException('Arquivo inválido aceito');};
$temp=tempnam(sys_get_temp_dir(),'cogran-m6-unit-');
try{
    foreach(ModeloImportacao::catalog() as $type=>$model)foreach(['CSV','XLSX'] as $format){$data=[$model['colunas'],$model['exemplo']];file_put_contents($temp,$s->write($format,['Dados'=>$data,'Instrucoes'=>[['Modelo provisório','tecnico-v1']]]));$read=$s->read($temp,$format);$check($read===$data,'Modelo/validador '.$type.'/'.$format);}
    $data=[['codigo','texto'],['001','Acentuação; "texto" e linha' . "\n" . 'seguinte']];file_put_contents($temp,$s->write('CSV',['Dados'=>$data]));$check($s->read($temp,'CSV')===$data,'BOM, acentos, zeros e aspas/multilinha');
    file_put_contents($temp,"a,b\r\n1,\"2,50\"\r\n");$check($s->read($temp,'CSV')[1]===['1','2,50'],'CSV sem BOM e delimitador vírgula');
    foreach(["a;b\n1;\"aberto","a;b\n1;abc\"solta","a;b\n1;\"x\"resto","a;b\n1;\xFF","a;b\n1;\0",'PK arquivo falso'] as $bad){file_put_contents($temp,$bad);$reject(fn()=>$s->read($temp,'CSV'));}
    foreach(['=1+1','+CMD','-10','@SOMA','−1',"\t=1","  @x"] as $value)$check(PlanilhaService::safe($value)==="'".$value,'Neutraliza fórmula, inclusive espaços/controle');
    $check(PlanilhaService::safe('1.0100')==='1.0100'&&PlanilhaService::safe('Ação')==='Ação','Precisão e UTF-8 preservados');
    $base=$s->write('XLSX',['Dados'=>[['a'],['1']]]);
    foreach(['macro','formula','externa','entidade','corrompida','binaria'] as $case){file_put_contents($temp,$base);$z=new ZipArchive();$z->open($temp);
        if($case==='macro')$z->addFromString('xl/vbaProject.bin','nao executar');
        elseif($case==='formula')$z->addFromString('xl/worksheets/sheet1.xml','<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1"><f>1+1</f></c></row></sheetData></worksheet>');
        elseif($case==='externa')$z->addFromString('xl/externo.rels','<Relationships><Relationship TargetMode="External" Target="http://invalid.example/"/></Relationships>');
        elseif($case==='entidade')$z->addFromString('xl/extra.xml','<!DOCTYPE x [<!ENTITY e SYSTEM "file:///nao-ler">]><x>&e;</x>');
        elseif($case==='corrompida')$z->addFromString('xl/workbook.xml','<workbook>');
        else $z->addFromString('xl/conteudo.bin','conteudo');$z->close();$reject(fn()=>$s->read($temp,'XLSX'));
    }
    file_put_contents($temp,'nao e zip');$reject(fn()=>$s->read($temp,'XLSX'));
    file_put_contents($temp,$base);$z=new ZipArchive();$z->open($temp);$z->addFromString('xl/sharedStrings.xml','<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Cabeçalho</t></si><si><t>001</t></si></sst>');$z->addFromString('xl/worksheets/sheet1.xml','<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c></row><row r="2"><c r="A2" t="s"><v>1</v></c></row></sheetData></worksheet>');$z->close();$check($s->read($temp,'XLSX')===[['Cabeçalho'],['001']],'OOXML com sharedStrings, sem depender apenas do writer próprio');
    file_put_contents($temp,$base);$reject(fn()=>$s->read($temp,'CSV'));
    // Limites reais autorizados, sem substituir por números reduzidos.
    file_put_contents($temp,"a\n".str_repeat("1\n",$limits['max_linhas']));$check(count($s->read($temp,'CSV'))===$limits['max_linhas']+1,'Aceita10.000 linhas');
    file_put_contents($temp,"1\n",FILE_APPEND);$reject(fn()=>$s->read($temp,'CSV'));
    $bytes="a\n";$line=str_repeat('x',1000)."\n";while(strlen($bytes)+strlen($line)<$limits['max_bytes'])$bytes.=$line;$bytes.=str_repeat('y',$limits['max_bytes']-strlen($bytes));file_put_contents($temp,$bytes);
    clearstatcache(true,$temp);$check(filesize($temp)===$limits['max_bytes']&&count($s->read($temp,'CSV'))>1,'Aceita5MiB exatos com células válidas');file_put_contents($temp,'x',FILE_APPEND);clearstatcache(true,$temp);$reject(fn()=>$s->read($temp,'CSV'));unset($bytes);
    file_put_contents($temp,$base);$z=new ZipArchive();$z->open($temp);$z->addFromString('xl/bomba.xml',str_repeat('x',$limits['max_descompactado']+1));$z->close();clearstatcache(true,$temp);$reject(fn()=>$s->read($temp,'XLSX'));
    file_put_contents($temp,$base);$z=new ZipArchive();$z->open($temp);$size=0;for($i=0;$i<$z->numFiles;$i++)$size+=$z->statIndex($i)['size'];$budget=$limits['max_descompactado']-$size;$part='<r>';$block='<n>'.str_repeat('x',1000).'</n>';while(strlen($part)+strlen($block)+11<$budget)$part.=$block;$part.='<n>'.str_repeat('x',$budget-strlen($part)-11).'</n></r>';$z->addFromString('xl/auxiliar.xml',$part);$z->close();unset($part);clearstatcache(true,$temp);$check($s->read($temp,'XLSX')===[['a'],['1']],'Aceita25MiB descompactados exatos com XML em fluxo');
    file_put_contents($temp,"a\n".str_repeat('z',$limits['max_celula']+1));clearstatcache(true,$temp);$reject(fn()=>$s->read($temp,'CSV'));
    file_put_contents($temp,implode(';',array_fill(0,$limits['max_colunas']+1,'a'))."\n1");$reject(fn()=>$s->read($temp,'CSV'));
    echo "RF039/formatos/RNF011/RN044: $checks verificações aprovadas; limites reais e arquivos sintéticos.\n";
}finally{if(is_file($temp))unlink($temp);}
