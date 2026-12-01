<?php
declare(strict_types=1);
require __DIR__.'/../support/memoria_m5.php';
use Cogran\Services\{ProducaoService,ParametroConsumoService,ConflitoEdicaoException};
[$p,,$policy]=memoriaM5();$s=new ProducaoService($p,$policy);$param=new ParametroConsumoService($p,$policy);$key=bin2hex(random_bytes(24));$checks=0;
$check=static function(bool $v,string $m)use(&$checks):void{if(!$v)throw new RuntimeException($m);$checks++;};
$reject=static function(callable $f,string $class)use($check):void{try{$f();}catch(Throwable $e){$check($e instanceof $class,'Classe esperada '.$class.'; recebida '.get_class($e));return;}throw new RuntimeException('Inválido aceito');};
$before=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();$in=m5ProductionInput($s,1,$key);$id=$s->save(1,$in,$key);$d=$s->detail(1,$id,$key);
$check($d['production']['situacao']==='REGISTRADO','Registro inicial');$check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$before,'RF031 sem estoque');$check($d['production']['base_peso']==='PROCESSADO','Base explícita');
$reject(fn()=>$s->save(1,$in,$key),ConflitoEdicaoException::class);
foreach([['base_peso'=>''],['quantidade_aves'=>'0'],['peso_medio'=>'0'],['data_processamento'=>'2099-01-01'],['peso_medio'=>'1.0001']] as $bad)$reject(fn()=>$s->save(1,array_replace($in,['identificacao'=>'OUTRO'],$bad),$key),InvalidArgumentException::class);
$reject(fn()=>$s->form(m4User($p,5),$key),DomainException::class);
$pid=$param->save(1,1,m5ParameterInput($param,1,1,$key),$key);$hist=$param->history(1,1);$check(count($hist['history'])===1,'RF033 parâmetro persistido');
$reject(fn()=>$param->save(1,1,m5ParameterInput($param,1,1,$key,['fator'=>'-0.1']),$key),InvalidArgumentException::class);
$param->save(1,1,m5ParameterInput($param,1,1,$key,['vigencia_inicio'=>'2026-11-21','fator'=>'0.2']),$key);$hist=$param->history(1,1);$check(count($hist['history'])===2&&$hist['history'][0]['fator']==='0.150000','RF037 conserva fator anterior');$check($hist['history'][0]['vigencia_fim']==='2026-11-20','Fecha vigência anterior');
$reject(fn()=>$param->history(m4User($p,6),1),DomainException::class);$check(count($param->history(m4User($p,7),1)['history'])===2,'Auditor consulta parâmetros');
$f=$s->detail(1,$id,$key);$reject(fn()=>$s->confirm(1,$id,['_versao'=>$f['version'],'confirmar'=>'1'],$key),DomainException::class);
echo "RF031/RF033/RF037: $checks verificações aprovadas em SQLite isolado.\n";
