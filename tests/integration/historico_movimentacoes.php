<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../support/memoria_m3_integrado.php';
use Cogran\Services\{HistoricoMovimentacaoService,MovimentacaoComplementarService};
ensaioM2Parte2('RF022 histórico',static function($check,$reject):void{
    [$p,,$policy]=memoriaM3Integrado();$s=new HistoricoMovimentacaoService($p,$policy);$key='chave-ficticia';
    $c=new MovimentacaoComplementarService($p,$policy,null,static fn()=>'2026-11-19 17:00:30');
    $id=$c->register(1,'PERDA',movimentoComplementarInput($c,'PERDA',$key),$key);
    $all=$s->search(1,[]);$check($all['total']===2&&$all['money'],'Listagem completa autorizada');
    foreach([['tipo'=>'PERDA'],['insumo_id'=>'1','categoria_id'=>'1'],['usuario_id'=>'1'],['origem'=>'MANUAL'],['situacao'=>'CONFIRMADA'],['data_inicio'=>'2026-11-19','data_fim'=>'2026-11-19']] as $f)$check($s->search(1,$f)['total']>=1,'Filtro válido');
    $check($s->search(1,['tipo'=>'SAIDA'])['total']===0,'Vazio explícito');
    $detail=$s->detail(1,$id);$check($detail['movement']['saldo_posterior']==='10.0000'&&$detail['stock']['saldo']==='10.0','Snapshots e saldo atual');
    $check($s->search(2,['usuario_id'=>'1'])['total']===0,'PROPRIAS força usuário no SQL');
    $reject(static fn()=>$s->detail(2,$id),OutOfBoundsException::class,'Detalhe alheio invisível');
    $p->exec('INSERT INTO cargo_permissao VALUES(2,12,NULL)');
    $f=$c->form(2,'PERDA',1,null,$key);$own=movimentoComplementarInput($c,'PERDA',$key,['quantidade'=>'1']);$own['_versao']=$f['version'];$mine=$c->register(2,'PERDA',$own,$key);
    $ownPage=$s->search(2,['usuario_id'=>'1']);$check($ownPage['total']===1&&!$ownPage['money']&&!array_key_exists('custo_unitario',$ownPage['items'][0]),'PROPRIAS e omissão monetária');
    $check((int)$s->detail(2,$mine)['movement']['id']===$mine,'Detalhe próprio');
    foreach([['pagina'=>'0'],['tipo'=>'INJECTION'],['situacao'=>[]],['data_inicio'=>'2026-02-30'],['data_inicio'=>'2026-12-01','data_fim'=>'2026-11-01'],['insumo_id'=>'1 OR 1=1']] as $f)$reject(static fn()=>$s->search(1,$f),InvalidArgumentException::class,'Filtro inválido');
    $p->exec("UPDATE cargo_permissao SET escopo='OUTRO' WHERE cargo_id=2 AND permissao_id=10");$reject(static fn()=>$s->search(2,[]),DomainException::class,'Escopo desconhecido negado');
    for($n=0;$n<23;$n++)movimentoM2($p,1,'0.01',1,'2026-01-01',null,1);
    $page=$s->search(1,['pagina'=>'2']);$check($page['total']===26&&$page['page']===2&&count($page['items'])===6,'Paginação estável 20');
});
