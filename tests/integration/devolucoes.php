<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../support/memoria_m3_integrado.php';
use Cogran\Services\{MovimentacaoComplementarService,MovimentacaoService,ConflitoEdicaoException};
ensaioM2Parte2('RF019 devoluções',static function($check,$reject):void{
    [$p,,$policy]=memoriaM3Integrado();$key='chave-ficticia';$clock=static fn()=>'2026-11-19 17:00:30';
    $old=new MovimentacaoService($p,$policy,null,$clock);$f=$old->form(1,1,$key,'SAIDA');
    $origin=$old->exit(1,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','quantidade'=>'4','motivo_movimentacao_id'=>'2','documento'=>'ORIGEM','ocorrencia'=>$f['localNow']],$key);
    $s=new MovimentacaoComplementarService($p,$policy,null,$clock);
    $make=static fn(array $x=[])=>movimentoComplementarInput($s,'DEVOLUCAO',$key,$x,$origin);
    $v=$make(['quantidade'=>'3.25']);$id=$s->register(1,'DEVOLUCAO',$v,$key);$r=$p->query('SELECT * FROM movimentacao WHERE id='.$id)->fetch();
    $check($r['saldo_posterior']==='11.7500'&&(int)$r['movimentacao_referencia_id']===$origin,'Retorno e origem preservados');
    $check($s->form(1,'DEVOLUCAO',null,$origin,$key)['source']['remaining']==='0.7500','Limite acumulado');
    $reject(static fn()=>$s->register(1,'DEVOLUCAO',$v,$key),ConflitoEdicaoException::class,'Replay');
    foreach([['quantidade'=>'0.76'],['quantidade'=>'0'],['quantidade'=>'1.001'],['justificativa'=>'']] as $bad){$before=snapshotM2Parte2($p);$reject(static fn()=>$s->register(1,'DEVOLUCAO',$make($bad),$key),InvalidArgumentException::class,'Limite e validação');$check(snapshotM2Parte2($p)===$before,'Sem escrita inválida');}
    $id2=$s->register(1,'DEVOLUCAO',$make(['quantidade'=>'0.75']),$key);
    $check($s->form(1,'DEVOLUCAO',null,$origin,$key)['source']['remaining']==='0.0000','Devolução total em parcelas');
    $check($old->form(1,1,$key)['selected']['saldo']==='12.5000','Livro reconciliado');
    $reject(static fn()=>$s->register(1,'DEVOLUCAO',$make(['quantidade'=>'0.01']),$key),InvalidArgumentException::class,'Não excede original');
    $reject(static fn()=>$s->form(1,'DEVOLUCAO',null,1,$key),InvalidArgumentException::class,'Entrada não é origem');
    $reject(static fn()=>$s->form(1,'DEVOLUCAO',null,999,$key),OutOfBoundsException::class,'Origem inexistente');
    $reject(static fn()=>$s->form(2,'DEVOLUCAO',null,$origin,$key),DomainException::class,'Permissão negada');
    $p->exec('INSERT INTO cargo_permissao VALUES(2,13,NULL)');$reject(static fn()=>$s->form(2,'DEVOLUCAO',null,$origin,$key),DomainException::class,'Origem alheia não amplia PROPRIAS');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='DEVOLUCAO_REGISTRADA'")->fetchColumn()===2,'Auditorias de retorno');
});
