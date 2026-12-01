<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../support/memoria_m3_integrado.php';
use Cogran\Services\{MovimentacaoComplementarService,MovimentacaoService,ConflitoEdicaoException};
ensaioM2Parte2('RF018 perdas',static function($check,$reject):void{
    [$p,,$policy]=memoriaM3Integrado();$key='chave-ficticia';$s=new MovimentacaoComplementarService($p,$policy,null,static fn()=>'2026-11-19 17:00:30');
    $make=static fn(array $x=[])=>movimentoComplementarInput($s,'PERDA',$key,$x);
    $v=$make();$id=$s->register(1,'PERDA',$v,$key);$row=$p->query('SELECT * FROM movimentacao WHERE id='.$id)->fetch();
    $check($row['saldo_posterior']==='10.0000'&&(int)$row['sinal']===-1,'Perda decimal exata');
    $check((int)$row['motivo_movimentacao_id']===3&&$row['justificativa']==='Ensaio fictício isolado','Causa e justificativa');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='PERDA_REGISTRADA'")->fetchColumn()===1,'Auditoria');
    $reject(static fn()=>$s->register(1,'PERDA',$v,$key),ConflitoEdicaoException::class,'Replay');
    foreach([['quantidade'=>'0'],['quantidade'=>'-1'],['quantidade'=>'1.001'],['quantidade'=>'11'],['motivo_movimentacao_id'=>'2'],['motivo_movimentacao_id'=>''],['justificativa'=>''],['ocorrencia'=>'2099-01-01T12:00'],['sinal'=>'1']] as $bad){
        $before=snapshotM2Parte2($p);$reject(static fn()=>$s->register(1,'PERDA',$make($bad),$key),InvalidArgumentException::class,'Validação negativa');$check(snapshotM2Parte2($p)===$before,'Sem mutação na negativa');
    }
    $p->exec('UPDATE motivo_movimentacao SET ativo=0 WHERE id=3');
    $reject(static fn()=>$s->register(1,'PERDA',$make(),$key),InvalidArgumentException::class,'Catálogo sem causa bloqueia');
    $p->exec('UPDATE motivo_movimentacao SET ativo=1 WHERE id=3');
    $reject(static fn()=>$s->form(2,'PERDA',1,null,$key),DomainException::class,'RBAC');
    $p->falharSql='INSERT INTO auditoria';$before=snapshotM2Parte2($p);
    $reject(static fn()=>$s->register(1,'PERDA',$make(['quantidade'=>'1']),$key),PDOException::class,'Falha de auditoria');
    $p->falharSql=null;$check(snapshotM2Parte2($p)===$before,'Rollback integral');
});
