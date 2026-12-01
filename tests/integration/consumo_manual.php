<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../support/memoria_m3_integrado.php';
use Cogran\Services\{MovimentacaoComplementarService,MovimentacaoService,ConflitoEdicaoException,InsumoConsultaService};
ensaioM2Parte2('RF020 consumo manual parcial',static function($check,$reject):void{
    [$p,,$policy]=memoriaM3Integrado();$key='chave-ficticia';$s=new MovimentacaoComplementarService($p,$policy,null,static fn()=>'2026-11-19 17:00:30');
    $make=static fn(array $x=[])=>movimentoComplementarInput($s,'CONSUMO',$key,$x);
    $id=$s->register(1,'CONSUMO',$make(),$key);$r=$p->query('SELECT * FROM movimentacao WHERE id='.$id)->fetch();
    $check((int)$r['tipo_movimentacao_id']===2&&$r['saldo_posterior']==='10.0000','Consumo exato');
    $check($r['origem_registro']==='MANUAL'&&$r['justificativa']!==''&&$r['custo_unitario']===null,'Sem cálculo/produção/custo fabricados');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='CONSUMO_REGISTRADO'")->fetchColumn()===1,'Auditoria');
    foreach([['quantidade'=>'0'],['quantidade'=>'11'],['quantidade'=>'1.001'],['justificativa'=>''],['calculo_consumo_id'=>'10'],['origem_registro'=>'CALCULO']] as $bad){$before=snapshotM2Parte2($p);$reject(static fn()=>$s->register(1,'CONSUMO',$make($bad),$key),InvalidArgumentException::class,'Validação/manual não finge M5');$check(snapshotM2Parte2($p)===$before,'Sem efeito indevido');}
    $reject(static fn()=>$s->form(2,'CONSUMO',1,null,$key),DomainException::class,'Sem permissão de gestão');
    $p->exec('INSERT INTO cargo_permissao VALUES(2,14,NULL)');$reject(static fn()=>$s->form(2,'CONSUMO',1,null,$key),DomainException::class,'Dois direitos de consumo requeridos');
    $p->exec('INSERT INTO cargo_permissao VALUES(2,15,NULL)');$check($s->form(2,'CONSUMO',1,null,$key)['state']['saldo']==='10.0000','Gestão autorizada por direitos existentes');
    $before=snapshotM2Parte2($p);$p->falharSql='INSERT INTO auditoria';$reject(static fn()=>$s->register(1,'CONSUMO',$make(['quantidade'=>'1']),$key),PDOException::class,'Falha de auditoria');$p->falharSql=null;$check(snapshotM2Parte2($p)===$before,'Rollback');
    $returned=$s->register(1,'DEVOLUCAO',movimentoComplementarInput($s,'DEVOLUCAO',$key,['quantidade'=>'1'],$id),$key);
    $check($s->form(1,'CONSUMO',1,null,$key)['state']['saldo']==='11.0000','Devolução vinculada ao consumo');
});
