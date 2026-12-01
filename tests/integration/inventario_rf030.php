<?php
declare(strict_types=1);
require_once __DIR__.'/../support/memoria_m4.php';
use Cogran\Services\{InventarioService,AjusteService,MovimentacaoService,ConflitoEdicaoException};
$checks=0;
function a30(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function e30(callable $f,string $class): void {try{$f();}catch(Throwable $e){a30($e instanceof $class,'Exceção: '.get_class($e));return;}throw new RuntimeException('Exceção ausente');}
[$p,,$policy]=memoriaM4();$s=new InventarioService($p,$policy);$adj=new AjusteService($p,$policy);$key=bin2hex(random_bytes(24));$operator=m4User($p,5);$supervisor=m4User($p,6);
$close=function(string $qty)use($s,$key):int{$id=$s->open(1,m4OpenInput($s,1,$key),$key);$f=$s->countForm(1,$id,$key);$it=(int)$f['items'][0]['id'];$s->count(1,$id,['_versao'=>$f['version'],'contagens'=>[(string)$it=>['quantidade'=>$qty,'observacao'=>'Histórico fictício']]],$key);$f=$s->closeForm(1,$id,$key);$s->close(1,$id,['_versao'=>$f['version'],'confirmar'=>'1'],$key);return $id;};
$id=$close('12.50');$first=$s->detail(1,$id,$key);$m3=new MovimentacaoService($p,$policy);$f=$m3->form(1,1,$key);$m3->entry(1,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','quantidade'=>'1','documento'=>'HIST-FICTICIO','ocorrencia'=>$f['localNow']],$key);
$id2=$close('13.50');$second=$s->detail(1,$id2,$key);$previous=array_values($second['comparisons'])[0];a30((int)$previous['inventario_id']===$id&&$previous['saldo_virtual_corte']==='12.5000','Comparação consecutiva preservada');
a30($s->detail(1,$id,$key)['items']===$first['items'],'Movimento posterior não altera fotografia antiga');
$p->exec("UPDATE insumo SET nome='Nome posterior fictício' WHERE id=1; UPDATE insumo_custo SET custo_unitario='999.0000';");a30($s->detail(1,$id,$key)['items']===$first['items'],'Cadastros e custos posteriores não reescrevem histórico');
a30($s->search(1,['responsavel_id'=>'1','situacao'=>'ENCERRADO','insumo_id'=>'1'])['total']===2,'Filtros combinados de histórico');
e30(fn()=>$s->search(1,['data_inicio'=>'2026-02-30']),InvalidArgumentException::class);e30(fn()=>$s->search(1,['data_inicio'=>'2026-11-21','data_fim'=>'2026-11-20']),InvalidArgumentException::class);
$limited=$s->detail($supervisor,$id,$key);a30(($limited['limited']??false)&&$limited['items']===[]&&$limited['counts']===[]&&!str_contains(json_encode($limited),'saldo_virtual_corte'),'Escopo Supervisor preservado');
$f=$adj->newForm($operator,null,1,$key);$req=$adj->request($operator,['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>'','insumo_id'=>'1','quantidade'=>'1','causa_divergencia_id'=>'1','motivo'=>'Pedido fictício','justificativa_quantidade'=>'Avulso fictício','confirmar'=>'1'],$key);
$limited=$adj->detail($supervisor,$req,$key);a30(!str_contains(json_encode($limited),'quantidade_solicitada')&&!str_contains(json_encode($limited),'saldo'),'Complementação sem quantidades ou saldos');
$adj->complement($supervisor,$req,['_versao'=>$limited['version'],'informacao'=>'Relato fictício de produção sem dados oficiais'],$key);
a30(count($adj->detail(1,$req,$key)['events'])===2,'Complemento visível na auditoria autorizada');
$event=$adj->detail($supervisor,$req,$key)['events'][0];a30(json_decode($event['valores_posteriores'],true)['origem']==='RELATO_MANUAL','Não confundir relato com integração M5');
$f=$adj->detail(1,$req,$key);$adj->decide(1,$req,['_versao'=>$f['version'],'decisao'=>'REJEITADO','quantidade'=>'','motivo_decisao'=>'Ensaio fictício','confirmar'=>'1'],$key);e30(fn()=>$adj->complement($supervisor,$req,['_versao'=>$limited['version'],'informacao'=>'Texto posterior'],$key),ConflitoEdicaoException::class);
a30(!str_contains(json_encode($adj->search($supervisor,[])['rows']),'quantidade'),'Listagem Supervisor sem quantidades');
a30($s->detail(m4User($p,7),$id,$key)['inventory']['situacao']==='ENCERRADO','Auditor consulta sem alteração');
echo "RF030/escopo Supervisor SQLite: $checks verificações aprovadas.\n";
