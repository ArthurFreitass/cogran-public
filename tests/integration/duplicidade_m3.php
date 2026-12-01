<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../support/memoria_m3_integrado.php';
use Cogran\Services\{MovimentacaoComplementarService,PossivelDuplicidadeException,ConflitoEdicaoException};
ensaioM2Parte2('RF023 duplicidade manual integrada',static function($check,$reject):void{
    foreach(['PERDA','CONSUMO','DEVOLUCAO'] as $kind){
        [$p,,$policy]=memoriaM3Integrado();$key='chave-ficticia';$clock=(object)['now'=>'2026-11-19 17:00:30'];$s=new MovimentacaoComplementarService($p,$policy,null,static fn()=>$clock->now);$origin=null;
        if($kind==='DEVOLUCAO')$origin=$s->register(1,'CONSUMO',movimentoComplementarInput($s,'CONSUMO',$key,['quantidade'=>'8']),$key);
        $make=static fn(array $x=[])=>movimentoComplementarInput($s,$kind,$key,array_replace(['quantidade'=>'1'],$x),$origin);
        $id=$s->register(1,$kind,$make(),$key);$v=$make(['documento'=>'OUTRA-REFERENCIA']);$before=snapshotM2Parte2($p);$warning=null;
        try{$s->register(1,$kind,$v,$key);}catch(PossivelDuplicidadeException $e){$warning=$e;}
        $check($warning!==null&&snapshotM2Parte2($p)===$before,'Aviso sem escrita '.$kind);
        $confirm=$v+['confirmar_semelhante'=>'1','_duplicidade'=>$warning->confirmation['token'],'_expira_duplicidade'=>$warning->confirmation['expires'],'justificativa_duplicidade'=>'Nova movimentação fictícia deliberada'];
        foreach([['_duplicidade'=>'alterada'],['justificativa'=>'OUTRA'],['quantidade'=>'0.99'],['documento'=>'ALTERADO']] as $x)$reject(static fn()=>$s->register(1,$kind,array_replace($confirm,$x),$key),ConflitoEdicaoException::class,'Ticket vincula proposta '.$kind);
        $reject(static fn()=>$s->register(1,$kind,array_replace($confirm,['justificativa_duplicidade'=>'']),$key),InvalidArgumentException::class,'Justificativa adicional '.$kind);
        $new=$s->register(1,$kind,$confirm,$key);
        $check($new!==$id&&(int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='DUPLICIDADE_CONFIRMADA'")->fetchColumn()===1,'Confirmação auditada '.$kind);
        $reject(static fn()=>$s->register(1,$kind,$confirm,$key),ConflitoEdicaoException::class,'Replay confirmado '.$kind);
        $clock->now='2026-11-19 17:05:31';$s->register(1,$kind,$make(),$key);$check(true,'Fora da janela '.$kind);
    }
});
