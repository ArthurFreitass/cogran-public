<?php
declare(strict_types=1);
require_once __DIR__.'/../support/memoria_m4.php';
use Cogran\Services\{AjusteService,InventarioService,ConflitoEdicaoException};
$checks=0;
function a28(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function e28(callable $f,string $class): void {try{$f();}catch(Throwable $e){a28($e instanceof $class,'Exceção: '.get_class($e).' '.$e->getMessage());return;}throw new RuntimeException('Exceção ausente');}
[$p,,$policy]=memoriaM4();$s=new AjusteService($p,$policy);$key=bin2hex(random_bytes(24));$op=m4User($p,5);
$f=$s->newForm($op,null,1,$key);$in=['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>'','insumo_id'=>'1','quantidade'=>'-1','causa_divergencia_id'=>'1','motivo'=>'Pedido fictício','justificativa_quantidade'=>'Conferência avulsa fictícia','confirmar'=>'1'];
e28(fn()=>$s->request($op,array_replace($in,['justificativa_quantidade'=>'']),$key),InvalidArgumentException::class);
e28(fn()=>$s->request($op,array_replace($in,['quantidade'=>'0']),$key),InvalidArgumentException::class);
e28(fn()=>$s->request($op,array_replace($in,['causa_divergencia_id'=>'2']),$key),InvalidArgumentException::class);
e28(fn()=>$s->request($op,array_replace($in,['quantidade'=>'1.00001']),$key),InvalidArgumentException::class);
e28(fn()=>$s->newForm(m4User($p,6),null,1,$key),DomainException::class);
$mov=(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn();$id=$s->request($op,$in,$key);a28($s->request($op,$in,$key)===$id,'Reenvio idempotente');
e28(fn()=>$s->request($op,array_replace($in,['quantidade'=>'-2']),$key),ConflitoEdicaoException::class);
a28((int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$mov,'Solicitação não altera saldo');
$r=$s->detail(1,$id,$key);a28($r['request']['situacao']==='PENDENTE'&&$r['request']['quantidade_sugerida']===null&&count($r['events'])===1,'Avulsa rastreável sem sugestão fictícia');
$iv=new InventarioService($p,$policy);$inventory=$iv->open(1,m4OpenInput($iv,1,$key),$key);
for($n=0;$n<2;$n++){$cf=$iv->countForm(1,$inventory,$key);$it=(int)$cf['items'][0]['id'];$iv->count(1,$inventory,['_versao'=>$cf['version'],'contagens'=>[(string)$it=>['quantidade'=>'10','observacao'=>'']]],$key);}
$cf=$iv->closeForm(1,$inventory,$key);$iv->close(1,$inventory,['_versao'=>$cf['version'],'confirmar'=>'1'],$key);$d=(int)$p->query('SELECT id FROM divergencia')->fetchColumn();
$f=$s->newForm($op,$d,null,$key);$in=['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>(string)$d,'insumo_id'=>'1','quantidade'=>'-2.50','causa_divergencia_id'=>'1','motivo'=>'Diferença fictícia','justificativa_quantidade'=>'','confirmar'=>'1'];
e28(fn()=>$s->request($op,array_replace($in,['quantidade'=>'-2']),$key),InvalidArgumentException::class);
$id2=$s->request($op,$in,$key);a28($s->request($op,$in,$key)===$id2,'Reenvio vinculado mesmo após tratamento');
$f2=$s->newForm($op,$d,null,$key);e28(fn()=>$s->request($op,array_replace($in,['_versao'=>$f2['version'],'_operacao'=>$f2['operation']]),$key),ConflitoEdicaoException::class);
a28($p->query('SELECT situacao_tratamento FROM divergencia')->fetchColumn()==='EM_TRATAMENTO','Tratamento iniciado');
$before=(int)$p->query('SELECT COUNT(*) FROM solicitacao_ajuste')->fetchColumn();$f=$s->newForm($op,null,1,$key);$bad=array_replace($in,['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>'','justificativa_quantidade'=>'Pedido fictício']);$p->falharSql='INSERT INTO auditoria';
e28(fn()=>$s->request($op,$bad,$key),PDOException::class);$p->falharSql=null;a28((int)$p->query('SELECT COUNT(*) FROM solicitacao_ajuste')->fetchColumn()===$before,'Rollback pedido/auditoria');
$f=$s->newForm($op,null,1,$key);$multi=['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>'','insumo_id'=>'1','quantidade'=>'+1','causa_divergencia_id'=>'1','motivo'=>"Pedido fictício\r\nSegunda linha",'justificativa_quantidade'=>"Conferência\nAvulsa",'confirmar'=>'1'];
e28(fn()=>$s->request($op,array_replace($multi,['motivo'=>"Texto\x00inválido"]),$key),InvalidArgumentException::class);
$multiId=$s->request($op,$multi,$key);$mr=$s->detail(1,$multiId,$key)['request'];a28($mr['motivo']==="Pedido fictício\nSegunda linha"&&$mr['quantidade_solicitada']==='1.0000','Texto multilinha e acréscimo com sinal explícito preservados sem controles proibidos');
echo "RF028 SQLite: $checks verificações aprovadas.\n";
