<?php
declare(strict_types=1);
require_once __DIR__.'/../support/memoria_m4.php';
use Cogran\Services\{InventarioService,ConflitoEdicaoException};
$checks=0;
function a27(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function e27(callable $f,string $class): void {try{$f();}catch(Throwable $e){a27($e instanceof $class,'Exceção: '.get_class($e));return;}throw new RuntimeException('Exceção ausente');}
[$p,,$policy]=memoriaM4();$s=new InventarioService($p,$policy);$key=bin2hex(random_bytes(24));$id=$s->open(1,m4OpenInput($s,1,$key),$key);
for($i=0;$i<2;$i++){$f=$s->countForm(1,$id,$key);$it=(int)$f['items'][0]['id'];$s->count(1,$id,['_versao'=>$f['version'],'contagens'=>[(string)$it=>['quantidade'=>'10','observacao'=>'Teste fictício']]],$key);}
$f=$s->closeForm(1,$id,$key);$s->close(1,$id,['_versao'=>$f['version'],'confirmar'=>'1'],$key);$d=(int)$p->query('SELECT id FROM divergencia')->fetchColumn();
$list=$s->divergences(1,['inventario_id'=>(string)$id,'tolerancia'=>'FORA','ordem'=>'percentual']);a27($list['total']===1,'Filtro/ordenação de divergências');
$a=$s->analysis(1,$d,$key);a27($a['divergence']['diferenca_quantidade']==='-2.5000'&&$a['divergence']['valor_divergencia']==='-25.00','Apuração e valor');a27(count($a['counts'])===2&&count($a['movements'])===1,'Recontagens e contexto M3 real');
$operator=m4User($p,5);$noMoney=$s->analysis($operator,$d,$key);a27(!array_key_exists('valor_divergencia',$noMoney['divergence'])&&!array_key_exists('custo_unitario_corte',$noMoney['divergence']),'Sem exposição monetária');
e27(fn()=>$s->divergences($operator,['ordem'=>'valor']),InvalidArgumentException::class);e27(fn()=>$s->analysis(m4User($p,6),$d,$key),DomainException::class);
e27(fn()=>$s->classify($operator,$d,['_versao'=>$noMoney['version'],'causa_divergencia_id'=>'1','observacao'=>'Teste'],$key),DomainException::class);
e27(fn()=>$s->classify(1,$d,['_versao'=>$a['version'],'causa_divergencia_id'=>'2','observacao'=>'Teste'],$key),InvalidArgumentException::class);
$s->classify(1,$d,['_versao'=>$a['version'],'causa_divergencia_id'=>'1','observacao'=>'Análise fictícia'],$key);
e27(fn()=>$s->classify(1,$d,['_versao'=>$a['version'],'causa_divergencia_id'=>'1','observacao'=>'Reenvio'],$key),ConflitoEdicaoException::class);
$a=$s->analysis(1,$d,$key);a27(count($a['events'])===1&&$a['divergence']['causa_divergencia_id']==='1','Classificação auditada');
$p->exec("UPDATE insumo SET nome='Nome posterior fictício' WHERE id=1; UPDATE insumo_custo SET custo_unitario='999.0000' WHERE id=1;");
$a=$s->analysis(1,$d,$key);a27($a['divergence']['nome_corte']==='Material fictício'&&$a['divergence']['valor_divergencia']==='-25.00','Cadastro/custo posteriores não reescrevem corte');
echo "RF027 SQLite: $checks verificações aprovadas.\n";
