<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m2_parte2.php';
use Cogran\Services\{InsumoManutencaoService,InsumoConsultaService,ConflitoEdicaoException};
ensaioM2Parte2('RF014 reposição',static function($check,$reject):void{
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoManutencaoService($p,$policy);$r=new InsumoConsultaService($p,$policy);$key='ficticia-parametros';
    $form=static fn()=>$s->form(1,1,'params',$key);$input=static fn(array $v)=>['_versao'=>$form()['version'],'confirmar'=>'1','vigencia_parametros'=>$form()['paramDate']]+$v;
    $before=snapshotM2Parte2($p);$v=$input(['dias_seguranca'=>'16']);$s->save(1,1,'params',$v,$key);$history=$p->query('SELECT * FROM insumo_parametro_reposicao ORDER BY id')->fetchAll();
    $check(count($history)===2&&(int)$history[1]['dias_seguranca']===16&&$history[1]['estoque_minimo']==='5.0000'&&(int)$history[1]['prazo_reposicao_dias']===7&&(int)$history[1]['janela_analise_dias']===5,'Alteração individual preserva demais parâmetros');
    $check($history[0]['vigencia_fim']===gmdate('Y-m-d',time()-86400)&&$history[1]['vigencia_inicio']===gmdate('Y-m-d')&&(int)$history[1]['usuario_id']===1,'Vigência e autoria');
    $check($r->detail(1,1)['item']['parametros']['dias_seguranca']===16,'Parâmetro vigente');
    $check(snapshotM2Parte2($p)['insumo_custo']===$before['insumo_custo']&&snapshotM2Parte2($p)['movimentacao']===$before['movimentacao'],'Não confunde reposição com custos/movimentação');
    $ev=$p->query("SELECT * FROM auditoria WHERE acao='REPOSICAO_VERSIONADA'")->fetch();$check((int)$ev['usuario_id']===1&&(int)json_decode($ev['valores_anteriores'],true)['dias_seguranca']===15&&(int)json_decode($ev['valores_posteriores'],true)['dias_seguranca']===16,'Auditoria antes/depois');
    $reject(static fn()=>$s->save(1,1,'params',$v,$key),ConflitoEdicaoException::class,'Conflito de parâmetros');
    $before=snapshotM2Parte2($p);$check(!$s->save(1,1,'params',$input(['dias_seguranca'=>'16']),$key)['changed']&&snapshotM2Parte2($p)===$before,'Sem mudança não versiona');
    $check(!$s->save(1,1,'params',$input(['estoque_minimo'=>'5.00']),$key)['changed'],'Mínimo equivalente não cria versão');
    foreach([['estoque_minimo'=>'-1'],['estoque_minimo'=>'0.001'],['dias_seguranca'=>'-1'],['dias_seguranca'=>'65536'],['prazo_reposicao_dias'=>'0'],['janela_analise_dias'=>'0'],['janela_analise_dias'=>[]],['ativo'=>'0'],['vigencia_parametros'=>gmdate('Y-m-d'),'dias_seguranca'=>'17']] as $change){$bad=array_replace($input([]),$change);$before=snapshotM2Parte2($p);$reject(static fn()=>$s->save(1,1,'params',$bad,$key),InvalidArgumentException::class,'Parâmetro ou data inválida');$check(snapshotM2Parte2($p)===$before,'Rejeição atômica');}
    foreach(['estoque_minimo'=>'6.25','prazo_reposicao_dias'=>'8','janela_analise_dias'=>'6'] as $field=>$value){$old=$form()['values'];$s->save(1,1,'params',$input([$field=>$value]),$key);$new=$form()['values'];$check((string)$new[$field]===$value,'Campo alterado individualmente '.$field);foreach(['estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias'] as $other)if($other!==$field)$check((string)$new[$other]===(string)$old[$other],'Demais campos preservados');}
    $newDate=$form()['paramDate'];$s->save(1,1,'params',$input(['estoque_minimo'=>'']),$key);$check($form()['values']['estoque_minimo']==='','Campo próprio ausente permitido');
    $p->exec("INSERT INTO parametro_global VALUES(1,'estoque_minimo','3.50','2000-01-01',NULL,'Somente fixture',1),(2,'dias_seguranca','99','2000-01-01',NULL,'Somente fixture',1)");
    // Avalia uma data isolada posterior às versões: não altera o relógio real.
    $repo=new \Cogran\Repositories\InsumoConsultaRepository($p);$row=$r->enrich([$repo->detail(1)],false,$newDate.' 12:00:00')[1];
    $check($row['parametros']['estoque_minimo']==='3.5000'&&$row['fontes']['estoque_minimo']==='global','Fallback individual vigente');$check($row['parametros']['dias_seguranca']===16&&$row['fontes']['dias_seguranca']==='insumo','Configuração própria não substituída pelo global');
    $p->exec("UPDATE parametro_global SET vigencia_fim='2000-01-02' WHERE id=1");$row=$r->enrich([$repo->detail(1)],false,$newDate.' 12:00:00')[1];$check($row['parametros']['estoque_minimo']===null&&$row['fontes']['estoque_minimo']==='ausente','Sem global vigente não inventa valor');
    $v=$input(['dias_seguranca'=>'25']);$before=snapshotM2Parte2($p);$p->exec("CREATE TRIGGER falha_parametro_final BEFORE INSERT ON auditoria WHEN NEW.acao='REPOSICAO_VERSIONADA' BEGIN SELECT RAISE(ABORT,'Falha isolada'); END");$reject(static fn()=>$s->save(1,1,'params',$v,$key),ConflitoEdicaoException::class,'Falha após inserir nova versão (constraint SQLite 19 traduzida)');$check(snapshotM2Parte2($p)===$before,'Rollback inclui fechamento e nova versão');$p->exec('DROP TRIGGER falha_parametro_final');
    $p->exec('UPDATE insumo SET ativo=0 WHERE id=1');$reject(static fn()=>$s->save(1,1,'params',$input(['dias_seguranca'=>'25']),$key),InvalidArgumentException::class,'Exige ativo');$p->exec('UPDATE insumo SET ativo=1 WHERE id=1');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=9');$reject(static fn()=>$form(),DomainException::class,'RBAC reposição');
    // Base real apenas na fixture: CMD=1, PP=22; mínimo proposto 30 gera aviso.
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoManutencaoService($p,$policy);movimentoM2($p,2,'5.0000',-1,gmdate('Y-m-d H:i:s',time()-60));$v=['_versao'=>$s->form(1,1,'params',$key)['version'],'confirmar'=>'1','estoque_minimo'=>'30','vigencia_parametros'=>gmdate('Y-m-d')];$out=$s->save(1,1,'params',$v,$key);$check($out['warning']!==null,'Aviso mínimo supera PP com base válida');
});
