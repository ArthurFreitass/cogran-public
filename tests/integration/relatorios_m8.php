<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../support/memoria_m8.php';
use Cogran\Services\{RelatorioService,RelatorioApresentacao,RelatorioCatalogo};
[$p,,$policy]=memoriaM8();$s=new RelatorioService($p,$policy);$n=0;
$check=static function(bool $ok,string $label)use(&$n){if(!$ok)throw new RuntimeException($label);$n++;};
$reject=static function(callable $f,string $class)use($check){try{$f();}catch(Throwable $e){$check($e instanceof $class,'Rejeição '.$class.'; recebida '.get_class($e));return;}throw new RuntimeException('Inválido aceito.');};
$today=Cogran\Services\DadosConsumo::today();$period=['data_inicio'=>(new DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d'),'data_fim'=>$today];
$before=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
$check(count($s->form(1)['catalog'])===8,'Oito relatórios ERS');
$supervisor=m4User($p,6);$operator=m4User($p,5);$auditor=m4User($p,7);$manager=m4User($p,4);
$check(array_keys($s->form($supervisor)['catalog'])===['CONSUMO'],'Supervisor somente consumo');
$reject(fn()=>$s->form($operator),DomainException::class);
$cases=['ESTOQUE'=>[],'CRITICO'=>[],'CUSTOS'=>$period,'MOVIMENTACOES'=>$period,'INVENTARIOS'=>$period,'DIVERGENCIAS'=>$period,'CONSUMO'=>$period+['insumo_id'=>'1','fonte'=>'INFORMADO_DIRETO'],'HISTORICO'=>$period+['entidade'=>'PARAMETROS']];
foreach($cases as $type=>$input){$r=$s->emit(1,$type,$input);$check(isset($r['total'],$r['columns'],$r['emitted'])&&$r['page']===1,'Geração '.$type);$check(count($r['rows'])<=25,'Paginação '.$type);}
$r=$s->emit(1,'ESTOQUE',['insumo_id'=>'1']);$check($r['rows'][0]['valor_estoque']==='37500.0000','Valor RF043 / estoque coerente');
$check($r['rows'][0]['saldo']==='3000.0000'&&$r['rows'][0]['cobertura']==='30.000000','Saldo/cobertura M7 reutilizados');
$check(count($s->emit(1,'ESTOQUE',[])['summary']['Saldo por unidade'])===2,'Unidades não somadas');
$movement=$s->emit(1,'MOVIMENTACOES',$period);$requiredMovement=['id','insumo_id','tipo_movimentacao_id','motivo_movimentacao_id','quantidade','sinal','data_hora_ocorrencia','data_hora_registro','usuario_id','justificativa','documento_referencia','fornecedor','custo_unitario','origem_registro','eh_estorno','movimentacao_referencia_id','situacao','saldo_anterior','saldo_posterior','importacao_id','calculo_consumo_id','solicitacao_ajuste_id'];$check(array_diff($requiredMovement,array_keys($movement['columns']))===[],'Todas as colunas operacionais do modelo de movimentação disponíveis ao autorizado');
$reject(fn()=>$s->emit($supervisor,'ESTOQUE',[]),DomainException::class);
$reject(fn()=>$s->emit(1,'CONSUMO',$period+['insumo_id'=>'1']),InvalidArgumentException::class);
$reject(fn()=>$s->emit(1,'MOVIMENTACOES',['usuario_id'=>['1']]),InvalidArgumentException::class);
$reject(fn()=>$s->emit(1,'ESTOQUE',['extra'=>'1']),InvalidArgumentException::class);
$reject(fn()=>$s->emit(1,'ESTOQUE',['ordem'=>'id; DROP TABLE usuario']),InvalidArgumentException::class);
$reject(fn()=>$s->emit(1,'MOVIMENTACOES',['data_inicio'=>'2026-11-22','data_fim'=>'2026-10-24']),InvalidArgumentException::class);
$check(isset($s->emit(1,'ESTOQUE',['data_fim'=>'2026-01-01'])['rows']),'Data-base histórica sem período implícito invertido');
$reject(fn()=>$s->emit(1,'HISTORICO',$period),InvalidArgumentException::class);
foreach(['MOVIMENTACOES','AJUSTES','IMPORTACOES','PARAMETROS'] as $entity)$check(isset($s->emit($auditor,'HISTORICO',$period+['entidade'=>$entity])['rows']),'Histórico por entidade '.$entity);
$check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$before,'Relatórios não movimentam estoque');
$snapshot=$s->emit(1,'ESTOQUE',[]);$p->exec("UPDATE insumo SET nome='Nome alterado somente na fixture' WHERE id=1");$check($s->printSnapshot(1,$snapshot)['rows']===$snapshot['rows'],'Impressão da página exata mesmo após alteração da fonte');
$reject(fn()=>$s->printSnapshot($manager,$snapshot),DomainException::class);
$expired=$snapshot;$expired['emitted']='2020-01-01 00:00:00';$reject(fn()=>$s->printSnapshot(1,$expired),DomainException::class);
$check(RelatorioApresentacao::cell('data','2026-10-24')==='24/10/2026','Data brasileira');
foreach(['CSV','XLSX'] as $format){$r=$s->emit(1,'MOVIMENTACOES',$period,'EXPORTACAO',$format);$check(strlen($r['bytes'])>100&&count($r['rows'])===$r['total'],'Exportação integral '.$format);}
$r=$s->emit(1,'ESTOQUE',['insumo_id'=>'4294967295']);$check($r['rows']===[]&&$r['total']===0,'Vazio sem dados fabricados');
$p->exec("INSERT INTO cargo_permissao VALUES(2,80,NULL)");$restricted=m4User($p,2);$noMoney=$s->emit($restricted,'ESTOQUE',[]);
$check(!isset($noMoney['columns']['custo_unitario'],$noMoney['columns']['valor_estoque']),'Valores monetários omitidos');
$reject(fn()=>$s->emit($restricted,'ESTOQUE',[],'EXPORTACAO'),DomainException::class);
$own=$s->emit($restricted,'MOVIMENTACOES',$period+['usuario_id'=>'1']);$check($own['total']===0&&$own['filters']['usuario_id']===$restricted,'PROPRIAS forçado no backend e nos filtros auditados');
$check(count($s->form($restricted)['users'])===1,'Opções de responsáveis não ampliam escopo');
$p->exec("INSERT INTO cargo_permissao SELECT 2,id,NULL FROM permissao WHERE codigo='exportar_dados'");$export=$s->emit($restricted,'ESTOQUE',[],'EXPORTACAO','CSV');$check(!str_contains($export['bytes'],'Custo unitário')&&!str_contains($export['bytes'],'Valor de estoque'),'CSV sem colunas financeiras');
$reject(fn()=>$s->printSnapshot($restricted,$noMoney),DomainException::class);
$beforeAudit=(int)$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();$p->falharSql='INSERT INTO auditoria';$failedAudit=false;try{$s->emit(1,'ESTOQUE',[]);}catch(PDOException $e){$failedAudit=true;}finally{$p->falharSql=null;}
$check($failedAudit&&(int)$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn()===$beforeAudit,'Emissão falha fechada quando auditoria falha');
$small=require dirname(__DIR__,2).'/config/relatorios.php';$small['max_exportacao']=1;$limited=new RelatorioService($p,$policy,$small);
$reject(fn()=>$limited->emit(1,'MOVIMENTACOES',$period,'EXPORTACAO'),InvalidArgumentException::class);
$small['max_exportacao']=10000;$small['max_bytes']=100;$limited=new RelatorioService($p,$policy,$small);$reject(fn()=>$limited->emit(1,'MOVIMENTACOES',$period,'EXPORTACAO'),InvalidArgumentException::class);
$danger='=EXEMPLO_SINTETICO()';$p->prepare('UPDATE insumo SET nome=? WHERE id=1')->execute([$danger]);$export=$s->emit(1,'ESTOQUE',['insumo_id'=>'1'],'EXPORTACAO','CSV');$check(str_contains($export['bytes'],"'=EXEMPLO_SINTETICO()"),'Fórmula CSV neutralizada pelo exportador M6');
$check(RelatorioApresentacao::cell('nome','2026-10-24')==='2026-10-24','Texto semelhante a data não é convertido');
$a=$s->emit(1,'MOVIMENTACOES',$period+['ordem'=>'id','direcao'=>'ASC']);$b=$s->emit(1,'MOVIMENTACOES',$period+['ordem'=>'id','direcao'=>'ASC','pagina'=>'2']);$check(count($a['rows'])===25&&count($b['rows'])===25&&$a['rows'][24]['id']<$b['rows'][0]['id'],'Paginação SQL determinística sem sobreposição');
$p->exec("INSERT INTO categoria(id,nome,ativo) VALUES(8,'Categoria vazia sintética',1)");$check($s->emit(1,'ESTOQUE',['categoria_id'=>'8'])['total']===0,'Categoria filtrada no banco');
$check(isset($s->emit($supervisor,'CONSUMO',$period+['insumo_id'=>'1','fonte'=>'APURADO_INVENTARIO'])['rows']),'Supervisor mantém consulta permitida');
echo "M8 relatórios: $n verificações aprovadas em SQLite isolado.\n";
