<?php
declare(strict_types=1);
require_once __DIR__.'/../support/memoria_m4.php';
use Cogran\Services\{InventarioService,ConflitoEdicaoException};
$checks=0;
function a24(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function e24(callable $f,string $class): void {try{$f();}catch(Throwable $e){a24($e instanceof $class,'Exceção inesperada: '.get_class($e).' / '.$e->getMessage());return;}throw new RuntimeException('Falha esperada: '.$class);}
[$p,,$policy]=memoriaM4();$s=new InventarioService($p,$policy,null,static fn()=>'2026-11-20 15:00:00');$key=bin2hex(random_bytes(24));
$in=m4OpenInput($s,1,$key);$id=$s->open(1,$in,$key);$before=$p->query('SELECT * FROM inventario_item')->fetchAll();
a24($id>0&&count($before)===1&&$before[0]['saldo_virtual_corte']==='12.5000','Fotografia oficial M3');
a24($s->open(1,$in,$key)===$id,'Reenvio idempotente');a24((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='INVENTARIO_ABERTO'")->fetchColumn()===1,'Auditoria única');
e24(fn()=>$s->open(1,array_replace($in,['motivo'=>'outro']),$key),ConflitoEdicaoException::class);
e24(fn()=>$s->open(1,m4OpenInput($s,1,$key),$key),ConflitoEdicaoException::class);
$f=$s->detail(1,$id,$key);$s->cancel(1,$id,['_versao'=>$f['version'],'confirmar'=>'1','motivo'=>'Teste fictício de cancelamento'],$key);
a24($s->detail(1,$id,$key)['inventory']['situacao']==='CANCELADO','Cancelamento preserva itens');
e24(fn()=>$s->open(1,m4OpenInput($s,1,$key,['tipo'=>'EXTRAORDINARIO']),$key),InvalidArgumentException::class);
e24(fn()=>$s->open(1,m4OpenInput($s,1,$key,['insumos'=>['9999']]),$key),InvalidArgumentException::class);
e24(fn()=>$s->open(1,m4OpenInput($s,1,$key,['responsaveis'=>[(string)m4User($p,6)]]),$key),InvalidArgumentException::class);
e24(fn()=>$s->newForm(m4User($p,6),$key),DomainException::class);
a24($s->search(m4User($p,6),[])['total']>=1,'Supervisor consulta metadados conforme escopo CONSUMO');
$id2=$s->open(1,m4OpenInput($s,1,$key,['escopo_tipo'=>'TODOS','insumos'=>[]]),$key);a24(count($s->detail(1,$id2,$key)['items'])>=1,'Escopo TODOS');
$f=$s->detail(1,$id2,$key);$s->cancel(1,$id2,['_versao'=>$f['version'],'confirmar'=>'1','motivo'=>'Teste fictício'],$key);
$id3=$s->open(1,m4OpenInput($s,1,$key,['escopo_tipo'=>'CATEGORIA','categoria_id'=>'1','insumos'=>[]]),$key);a24($id3>0,'Escopo categoria');
e24(fn()=>$p->exec("UPDATE inventario_item SET saldo_virtual_corte='0' WHERE id=1"),PDOException::class);
a24($p->query('SELECT * FROM inventario_item WHERE inventario_id='.$id)->fetchAll()===$before,'Histórico preservado');
$count=(int)$p->query('SELECT COUNT(*) FROM inventario')->fetchColumn();$p->falharSql='INSERT INTO auditoria';
$f=null;try{$f=$s->detail(1,$id3,$key);$s->cancel(1,$id3,['_versao'=>$f['version'],'confirmar'=>'1','motivo'=>'Falha fictícia'],$key);}catch(PDOException $e){}$p->falharSql=null;
a24($s->detail(1,$id3,$key)['inventory']['situacao']==='ABERTO','Rollback de cancelamento/auditoria');
echo "RF024 SQLite: $checks verificações aprovadas; não comprova concorrência MariaDB.\n";
