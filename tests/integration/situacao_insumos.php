<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m2_parte2.php';
use Cogran\Services\{InsumoManutencaoService,ConflitoEdicaoException};
ensaioM2Parte2('RF011 situação',static function($check,$reject):void{
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoManutencaoService($p,$policy);$key='ficticia-situacao';
    $p->exec("INSERT INTO insumo VALUES(2,'ZERO','Material zerado',NULL,1,1,1,NULL,'2026-01-01')");
    $input=static fn(int $id,string $action,array $extra=[])=>['_versao'=>$s->form(1,$id,'state',$key)['version'],'confirmar'=>'1','acao'=>$action]+$extra;
    $before=snapshotM2Parte2($p);$reject(static fn()=>$s->save(1,1,'state',$input(1,'desativar',['motivo'=>'Teste']),$key),InvalidArgumentException::class,'RN029 saldo positivo bloqueado');$check(snapshotM2Parte2($p)===$before,'ID com saldo preservado');
    foreach(['','   ',str_repeat('x',256)] as $reason)$reject(static fn()=>$s->save(1,2,'state',$input(2,'desativar',['motivo'=>$reason]),$key),InvalidArgumentException::class,'Motivo obrigatório e limitado');
    $p->exec("INSERT INTO solicitacao_ajuste(id,solicitante_id,situacao,insumo_id) VALUES(1,1,'PENDENTE',2)");$reject(static fn()=>$s->save(1,2,'state',$input(2,'desativar',['motivo'=>'Teste']),$key),InvalidArgumentException::class,'Ajuste pendente bloqueia');$p->exec("UPDATE solicitacao_ajuste SET situacao='REJEITADA' WHERE id=1");
    $old=snapshotM2Parte2($p);$v=$input(2,'desativar',['motivo'=>'Primeiro motivo']);$s->save(1,2,'state',$v,$key);$check((int)$s->form(1,2,'state',$key)['target']['ativo']===0,'Desativa saldo zero');
    $reject(static fn()=>$s->save(1,2,'state',$v,$key),ConflitoEdicaoException::class,'Conflito situação');
    $p->exec('UPDATE categoria SET ativo=0 WHERE id=1');$reject(static fn()=>$s->save(1,2,'state',$input(2,'ativar'),$key),InvalidArgumentException::class,'Reativação exige categoria ativa');$p->exec('UPDATE categoria SET ativo=1 WHERE id=1');
    $p->exec('UPDATE unidade_medida SET ativo=0 WHERE id=1');$reject(static fn()=>$s->save(1,2,'state',$input(2,'ativar'),$key),InvalidArgumentException::class,'Reativação exige unidade ativa');$p->exec('UPDATE unidade_medida SET ativo=1 WHERE id=1');
    $s->save(1,2,'state',$input(2,'ativar'),$key);$active=$s->form(1,2,'state',$key)['target'];$check((int)$active['ativo']===1&&$active['motivo_desativacao']==='Primeiro motivo','Ativo determinado por flag; último motivo preservado');
    $s->save(1,2,'state',$input(2,'desativar',['motivo'=>'Segundo motivo']),$key);$check($s->form(1,2,'state',$key)['target']['motivo_desativacao']==='Segundo motivo','Nova desativação atualiza motivo');
    $events=$p->query("SELECT * FROM auditoria WHERE entidade='insumo' ORDER BY id")->fetchAll();$check(array_column($events,'acao')===['INSUMO_DESATIVADO','INSUMO_REATIVADO','INSUMO_DESATIVADO'],'Ciclo auditado');
    $check(count(array_filter($events,static fn($r)=>(int)$r['usuario_id']===1&&(int)$r['entidade_id']===2&&$r['resultado']==='SUCESSO'))===3,'Operador/alvo/resultado');
    $check(json_decode($events[2]['valores_anteriores'],true)['motivo_desativacao']==='Primeiro motivo'&&json_decode($events[2]['valores_posteriores'],true)['motivo_desativacao']==='Segundo motivo','Histórico de motivos');
    foreach(['insumo_custo','insumo_parametro_reposicao','movimentacao','usuario'] as $t)$check(snapshotM2Parte2($p)[$t]===$old[$t],'Preserva '.$t);
    $v=$input(2,'ativar');$before=snapshotM2Parte2($p);$p->falharSql='INSERT INTO auditoria';$reject(static fn()=>$s->save(1,2,'state',$v,$key),PDOException::class,'Auditoria obrigatória');$p->falharSql=null;$check(snapshotM2Parte2($p)===$before,'Rollback situação');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=5');$reject(static fn()=>$s->form(1,2,'state',$key),DomainException::class,'RBAC situação');
});
