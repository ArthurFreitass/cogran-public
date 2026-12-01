<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m2_parte2.php';
use Cogran\Services\{InsumoManutencaoService,InsumoConsultaService,ConflitoEdicaoException};
ensaioM2Parte2('RF010 edição',static function($check,$reject):void{
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoManutencaoService($p,$policy);$key='ficticia-edicao';
    $form=static fn()=>$s->form(1,1,'edit',$key);$input=static fn(array $v)=>['_versao'=>$form()['version'],'confirmar'=>'1']+$v;
    $old=snapshotM2Parte2($p);$v=$input(['nome'=>'Nome corrigido','descricao'=>'Nova descrição','categoria_id'=>'2']);$s->save(1,1,'edit',$v,$key);
    $check($form()['values']['nome']==='Nome corrigido'&&(int)$form()['values']['categoria_id']===2,'Edição dos campos permitidos');
    $event=$p->query("SELECT * FROM auditoria WHERE acao='INSUMO_EDITADO'")->fetch();$check((int)$event['usuario_id']===1&&json_decode($event['valores_anteriores'],true)['nome']==='Material fictício'&&json_decode($event['valores_posteriores'],true)['nome']==='Nome corrigido','Auditoria antes/depois/autor');
    $reject(static fn()=>$s->save(1,1,'edit',$v,$key),ConflitoEdicaoException::class,'Aba antiga 409');
    foreach([['codigo'=>'OUTRO'],['unidade_medida_id'=>'2'],['categoria_id'=>'999'],['nome'=>''],['custo_unitario'=>'-1'],['custo_unitario'=>'1.00001'],['saldo'=>'9'],['confirmar'=>'0']] as $change){$before=snapshotM2Parte2($p);$bad=array_replace($input([]),$change);$reject(static fn()=>$s->save(1,1,'edit',$bad,$key),InvalidArgumentException::class,'Entrada proibida/inválida');$check(snapshotM2Parte2($p)===$before,'Erro sem alterações parciais');}
    $check(snapshotM2Parte2($p)['movimentacao']===$old['movimentacao'],'Movimento não reavaliado');
    $date=gmdate('Y-m-d');$s->save(1,1,'edit',$input(['custo_unitario'=>'12,50','vigencia_custo'=>$date]),$key);
    $history=$p->query('SELECT * FROM insumo_custo ORDER BY id')->fetchAll();$check(count($history)===2&&$history[0]['custo_unitario']==='10.0000'&&$history[1]['custo_unitario']==='12.5000','Custo anterior imutável e nova versão');
    $check($history[0]['vigencia_fim']===gmdate('Y-m-d',strtotime($date.' UTC')-86400)&&$history[1]['vigencia_inicio']===$date&&$history[1]['vigencia_fim']===null,'Vigências inclusivas sem sobreposição');
    $check((int)$history[1]['usuario_id']===1&&snapshotM2Parte2($p)['movimentacao']===$old['movimentacao'],'Autoria e RN048');
    $check((new InsumoConsultaService($p,$policy))->detail(1,1)['item']['custo_unitario']==='12.5000','Novo custo vigente');
    $before=snapshotM2Parte2($p);$check(!$s->save(1,1,'edit',$input(['custo_unitario'=>'12.5']),$key)['changed']&&snapshotM2Parte2($p)===$before,'No-op sem versão/auditoria');
    foreach([$date,'2026-02-30','2000-01-01','9999-12-31'] as $badDate){$before=snapshotM2Parte2($p);$reject(static fn()=>$s->save(1,1,'edit',$input(['nome'=>'Não persistir','custo_unitario'=>'15','vigencia_custo'=>$badDate]),$key),InvalidArgumentException::class,'Data ocupada/inválida');$check(snapshotM2Parte2($p)===$before,'Rollback da identificação junto ao custo');}
    $future=$form()['costDate'];$s->save(1,1,'edit',$input(['custo_unitario'=>'15','vigencia_custo'=>$future]),$key);$check((new InsumoConsultaService($p,$policy))->detail(1,1)['item']['custo_unitario']==='12.5000','Versão futura não antecipa vigência');
    foreach(['UPDATE insumo SET','UPDATE insumo_custo','INSERT INTO insumo_custo','INSERT INTO auditoria'] as $fault){$v=$input(['nome'=>'Rollback','custo_unitario'=>'19','vigencia_custo'=>$form()['costDate']]);$before=snapshotM2Parte2($p);$p->falharSql=$fault;$reject(static fn()=>$s->save(1,1,'edit',$v,$key),PDOException::class,'Falha injetada');$p->falharSql=null;$check(!$p->inTransaction()&&snapshotM2Parte2($p)===$before,'Rollback integral inclusive encerramento anterior');}
    $v=$input(['custo_unitario'=>'19','vigencia_custo'=>$form()['costDate']]);$before=snapshotM2Parte2($p);$p->exec("CREATE TRIGGER falha_custo_final BEFORE INSERT ON auditoria WHEN NEW.acao='CUSTO_VERSIONADO' BEGIN SELECT RAISE(ABORT,'Falha isolada'); END");$reject(static fn()=>$s->save(1,1,'edit',$v,$key),ConflitoEdicaoException::class,'Falha final traduzida pela constraint SQLite');$check(snapshotM2Parte2($p)===$before,'Rollback após novo custo inserido');$p->exec('DROP TRIGGER falha_custo_final');
    $p->exec("INSERT INTO insumo VALUES(2,'SEM-MOV','Sem movimentação',NULL,1,1,1,NULL,'2026-01-01');INSERT INTO insumo_parametro_reposicao(insumo_id,estoque_minimo,vigencia_inicio,usuario_id) VALUES(2,'5.5000','2026-01-01',1)");
    $token=$s->form(1,2,'edit',$key)['version'];$reject(static fn()=>$s->save(1,2,'edit',['_versao'=>$token,'confirmar'=>'1','unidade_medida_id'=>'2'],$key),InvalidArgumentException::class,'Nova precisão deve representar mínimo histórico');
    $s->save(1,2,'edit',['_versao'=>$token,'confirmar'=>'1','codigo'=>'SEM-MOV-EDITADO'],$key);$check($s->form(1,2,'edit',$key)['values']['codigo']==='SEM-MOV-EDITADO','Código pode mudar antes de qualquer movimento');
    $token=$s->form(1,2,'edit',$key)['version'];$reject(static fn()=>$s->save(1,2,'edit',['_versao'=>$token,'confirmar'=>'1','codigo'=>'ISOLADO-1'],$key),InvalidArgumentException::class,'Código duplicado na edição');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=8');$p->falharSql='insumo_custo';$hidden=$form();$check(!$hidden['money']&&$hidden['costs']===[]&&!array_key_exists('custo_unitario',$hidden['values']),'Form sem custo e sem leitura financeira');$p->falharSql=null;
    $beforeItem=$p->query('SELECT * FROM insumo')->fetchAll();$reject(static fn()=>$s->save(1,1,'edit',$input(['nome'=>'Tentativa','custo_unitario'=>'50']),$key),DomainException::class,'Adulteração financeira negada');$check($p->query('SELECT * FROM insumo')->fetchAll()===$beforeItem,'Negativa financeira desfaz nome');
    $p->exec('UPDATE categoria SET ativo=0 WHERE id=2');$check(count(array_filter($form()['categories'],static fn($r)=>(int)$r['id']===2))===1,'Categoria atual inativa preservada no formulário');
    $s->save(1,1,'edit',$input(['nome'=>'Ajuste permitido']),$key);$check((int)$form()['target']['categoria_id']===2,'Não troca categoria inativa silenciosamente');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=5');$reject(static fn()=>$form(),DomainException::class,'RBAC edição');
});
