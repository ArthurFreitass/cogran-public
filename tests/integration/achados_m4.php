<?php
declare(strict_types=1);
// Regressão do achado RF030; a asserção original permanece integral.
// Apenas SQLite em memória, sem configurações privadas ou dados do principal.
require_once __DIR__.'/../support/memoria_m4.php';
use Cogran\Services\AjusteService;
[$p,,$policy]=memoriaM4();$s=new AjusteService($p,$policy);$key=bin2hex(random_bytes(24));$supervisor=m4User($p,6);$manager=m4User($p,4);
$form=$s->newForm(1,null,1,$key);$id=$s->request(1,['_versao'=>$form['version'],'_operacao'=>$form['operation'],'divergencia_id'=>'','insumo_id'=>'1','quantidade'=>'1','causa_divergencia_id'=>'1','motivo'=>'Ensaio sintético','justificativa_quantidade'=>'Avulsa sintética','confirmar'=>'1'],$key);
$form=$s->detail($supervisor,$id,$key);$s->complement($supervisor,$id,['_versao'=>$form['version'],'informacao'=>'Relato sintético anterior à decisão'],$key);
$form=$s->detail($manager,$id,$key);$s->decide($manager,$id,['_versao'=>$form['version'],'decisao'=>'REJEITADO','quantidade'=>'','motivo_decisao'=>'Decisão sintética posterior ao complemento','confirmar'=>'1'],$key);
$persistedBefore=$p->query('SELECT * FROM auditoria ORDER BY id')->fetchAll();
$events=$s->detail(1,$id,$key)['events'];$actual=array_map('intval',array_column($events,'id'));$expected=$actual;sort($expected,SORT_NUMERIC);
if($actual!==$expected){fwrite(STDERR,"REPROVADO RF030: trilha mesclada apresenta complemento anterior depois da decisão; ordenar por ID/horário.\n");exit(1);}
$checks=1;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$check($persistedBefore===$p->query('SELECT * FROM auditoria ORDER BY id')->fetchAll(),'Leitura não modifica os eventos originais');
$check(count($events)===3&&count(array_unique($actual))===3,'Três eventos distintos preservados sem duplicação');
$repo=new \Cogran\Repositories\InventarioRepository($p);
$check($repo->adjustmentEvents(999999)===[]&&$repo->adjustmentEvents(999999,true)===[],'Listas vazias seguras nos dois escopos');
$only=$s->detail($supervisor,$id,$key)['events'];$check(count($only)===1&&$only[0]['acao']==='AJUSTE_COMPLEMENTO_PRODUCAO','Supervisor mantém somente complementos autorizados');

// Eventos sintéticos: IDs seguem inserção, horários deliberadamente não seguem.
// Isso distingue ordem cronológica de uma mera ordenação numérica dos IDs.
$target=1000000;$audit=new \Cogran\Repositories\AuditoriaRepository($p);
$append=static function(string $entity,string $action,string $time,int $actor,int $targetId)use($p,$audit):int{$audit->domainChanged($actor,$targetId,$action,$entity,['situacao'=>'FICTICIA'],['informacao'=>'Texto fictício <script> e justificativa preservada'],$time);return (int)$p->lastInsertId();};
$late=$append('solicitacao_ajuste','AJUSTE_REJEITADO','2033-01-01 12:00:02.000',$manager,$target);
$tie1=$append('complemento_ajuste','AJUSTE_COMPLEMENTO_PRODUCAO','2033-01-01 12:00:01.000',$supervisor,$target);
$tie2=$append('solicitacao_ajuste','AJUSTE_SOLICITADO','2033-01-01 12:00:01.000',1,$target);
$earliest=$append('complemento_ajuste','AJUSTE_COMPLEMENTO_PRODUCAO','2033-01-01 12:00:00.500',$supervisor,$target);
$append('divergencia','DIVERGENCIA_CLASSIFICADA','2033-01-01 11:00:00.000',1,$target);
$append('solicitacao_ajuste','AJUSTE_SOLICITADO','2033-01-01 11:00:00.000',1,$target+1);
$before=$p->query('SELECT * FROM auditoria ORDER BY id')->fetchAll();$out=$repo->adjustmentEvents($target);$ids=array_map('intval',array_column($out,'id'));
$check($ids===[$earliest,$tie1,$tie2,$late],'Horário é primário e ID desempata, mesmo com tipos intercalados');
$check($repo->adjustmentEvents($target)===$out,'Resultado determinístico em leituras repetidas');
$check(count($out)===4&&count(array_unique($ids))===4,'Não remove nem duplica eventos com mesmo horário');
$check(array_map('intval',array_column($repo->adjustmentEvents($target,true),'id'))===[$earliest,$tie1],'Projeção restrita também cronológica');
$expectedRows=[];foreach($ids as $eventId){$q=$p->prepare('SELECT id,data_hora_utc,usuario_id,acao,valores_anteriores,valores_posteriores FROM auditoria WHERE id=?');$q->execute([$eventId]);$expectedRows[]=$q->fetch();}
$check($out===$expectedRows,'Usuários, horários, ações e justificativas retornam sem alteração');
$check($before===$p->query('SELECT * FROM auditoria ORDER BY id')->fetchAll(),'Nenhuma escrita durante consulta da trilha');
$one=$repo->adjustmentEvents($target+1);$check(count($one)===1&&$one[0]['acao']==='AJUSTE_SOLICITADO','Lista com uma única origem/evento');
echo "RF030 ordem da trilha: $checks verificações aprovadas, SQLite em memória.\n";
