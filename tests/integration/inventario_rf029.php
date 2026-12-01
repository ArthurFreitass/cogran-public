<?php
declare(strict_types=1);
require_once __DIR__.'/../support/memoria_m4.php';
use Cogran\Services\{AjusteService,ConflitoEdicaoException,SaldoEstoqueService};
$checks=0;
function a29(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function e29(callable $f,string $class): void {try{$f();}catch(Throwable $e){a29($e instanceof $class,'Exceção: '.get_class($e).' '.$e->getMessage());return;}throw new RuntimeException('Exceção ausente');}
[$p,,$policy]=memoriaM4();$s=new AjusteService($p,$policy);$key=bin2hex(random_bytes(24));$op=m4User($p,5);$gestor=m4User($p,4);
$request=function(int $actor,string $qty)use($s,$key):int{$f=$s->newForm($actor,null,1,$key);return $s->request($actor,['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>'','insumo_id'=>'1','quantidade'=>$qty,'causa_divergencia_id'=>'1','motivo'=>'Teste fictício','justificativa_quantidade'=>'Conferência fictícia','confirmar'=>'1'],$key);};
$decision=static fn(array $f,string $kind='APROVADO',string $qty='-2',string $reason=''):array=>['_versao'=>$f['version'],'decisao'=>$kind,'quantidade'=>$qty,'motivo_decisao'=>$reason,'confirmar'=>'1'];
$id=$request(1,'-2');$f=$s->detail(1,$id,$key);e29(fn()=>$s->decide(1,$id,$decision($f),$key),DomainException::class);
$f=$s->detail($gestor,$id,$key);e29(fn()=>$s->decide($op,$id,$decision($f),$key),DomainException::class);
e29(fn()=>$s->decide($gestor,$id,$decision($f,'REJEITADO'),$key),InvalidArgumentException::class);
e29(fn()=>$s->decide($gestor,$id,$decision($f,'APROVADO','-3'),$key),InvalidArgumentException::class);
$mov=$s->decide($gestor,$id,$decision($f),$key);$m=$p->query('SELECT * FROM movimentacao WHERE id='.$mov)->fetch();
a29($m['origem_registro']==='AJUSTE'&&(int)$m['solicitacao_ajuste_id']===$id&&$m['saldo_anterior']==='12.5000'&&$m['saldo_posterior']==='10.5000','Ajuste oficial M3 e vínculo');
e29(fn()=>$s->decide($gestor,$id,$decision($f),$key),ConflitoEdicaoException::class);
a29((int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE solicitacao_ajuste_id='.$id)->fetchColumn()===1,'Um único movimento por decisão');
$id=$request($op,'-100');$f=$s->detail(1,$id,$key);$before=(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn();e29(fn()=>$s->decide(1,$id,$decision($f,'APROVADO','-100'),$key),InvalidArgumentException::class);
a29($s->detail(1,$id,$key)['request']['situacao']==='PENDENTE'&&(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$before,'Saldo negativo impede decisão e movimento');
$s->decide(1,$id,$decision($f,'REJEITADO','','Saldo insuficiente fictício'),$key);a29($s->detail(1,$id,$key)['request']['situacao']==='REJEITADO'&&(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$before,'Rejeição sem movimento');
$id=$request($op,'2');$f=$s->detail(1,$id,$key);$p->falharSql='INSERT INTO auditoria';e29(fn()=>$s->decide(1,$id,$decision($f,'APROVADO','2'),$key),PDOException::class);$p->falharSql=null;
a29($s->detail(1,$id,$key)['request']['situacao']==='PENDENTE'&&(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$before,'Rollback decisão/movimento/auditoria');
$p->falharSql='INSERT INTO movimentacao';e29(fn()=>$s->decide(1,$id,$decision($f,'APROVADO','2'),$key),PDOException::class);$p->falharSql=null;
a29($s->detail(1,$id,$key)['request']['situacao']==='PENDENTE','Rollback por falha no livro');
$p->exec("UPDATE insumo SET ativo=0 WHERE id=1");e29(fn()=>$s->decide(1,$id,$decision($s->detail(1,$id,$key),'APROVADO','2'),$key),InvalidArgumentException::class);$p->exec('UPDATE insumo SET ativo=1 WHERE id=1');
$f=$s->detail(1,$id,$key);$m=$s->decide(1,$id,$decision($f,'APROVADO','3','Quantidade revista e justificada'),$key);a29($m!==null,'Quantidade aprovada distinta justificada');
$id=$request($op,'1');$f=$s->detail(1,$id,$key);movimentoM2($p,1,'1.0000',1);e29(fn()=>$s->decide(1,$id,$decision($f,'APROVADO','1'),$key),ConflitoEdicaoException::class);
echo "RF029 SQLite: $checks verificações aprovadas; concorrência é coberta no runner MariaDB separado.\n";
