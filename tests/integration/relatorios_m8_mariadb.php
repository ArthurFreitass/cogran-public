<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../support/mariadb_m4.php';
require __DIR__.'/../support/memoria_m5.php';
use Cogran\Services\{RelatorioService,MovimentacaoService,ParametroConsumoService,ProducaoService,InventarioService,AjusteService};
$o=getopt('',['port:','datadir:','worker:','context:']);$p=null;$children=[];$checks=$failed=0;
$check=static function(bool $ok,string $why)use(&$checks){if(!$ok)throw new RuntimeException($why);$checks++;};
function m8Wait(string $dir,array $files): void {$until=microtime(true)+20;do{clearstatcache();$ready=true;foreach($files as $file)if(!is_file($dir.'/'.$file))$ready=false;if($ready)return;usleep(20000);}while(microtime(true)<$until);throw new RuntimeException('Barreira M8 expirou.');}
try{
    $p=m4Sandbox($o,isset($o['worker']));$dir=realpath($o['datadir']);$root=dirname(__DIR__,2);$policy=require $root.'/config/auth.php';
    if(isset($o['worker'])){
        $barrier=realpath($o['context']??'');if(!$barrier||strcasecmp(dirname($barrier),$dir)!==0||!preg_match('/\Abarrier-m8-[a-f0-9]{16}\z/',basename($barrier))||!in_array($o['worker'],['A','B'],true))throw new RuntimeException('Worker fora do isolado.');
        $context=json_decode(file_get_contents($barrier.'/context.json'),true,32,JSON_THROW_ON_ERROR);file_put_contents($barrier.'/ready-'.$o['worker'],'ok');m8Wait($barrier,['go']);
        $r=(new RelatorioService($p,$policy))->emit($context['actor'],'ESTOQUE',['insumo_id'=>(string)$context['item']]);file_put_contents($barrier.'/result-'.$o['worker'],json_encode(['total'=>$r['total'],'saldo'=>$r['rows'][0]['saldo'],'valor'=>$r['rows'][0]['valor_estoque']],JSON_THROW_ON_ERROR));exit(0);
    }
    instalarBancoIsolado($p,'cogran_m4_teste');
    $actors=[];foreach(['Administrador','Gestor de PCP','Operador de Estoque','Supervisor de Producao','Visualizador/Auditor'] as $name){$q=$p->prepare("INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) SELECT ?,?,?,id,1,0,UTC_TIMESTAMP() FROM cargo WHERE nome=?");$q->execute(['Pessoa sintética M8','m8-'.count($actors),password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$name]);$actors[$name]=(int)$p->lastInsertId();}
    $admin=$actors['Administrador'];$manager=$actors['Gestor de PCP'];$supervisor=$actors['Supervisor de Producao'];$auditor=$actors['Visualizador/Auditor'];
    $p->exec("INSERT INTO categoria(nome,ativo) VALUES('Categoria exclusivamente sintética M8',1)");$category=(int)$p->lastInsertId();$p->exec("INSERT INTO unidade_medida(sigla,nome,casas_decimais,ativo) VALUES('TS8','Unidade sintética M8',4,1)");$unit=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES('M8-SINTETICO','Material de teste M8',?,?,1,'2025-01-01')")->execute([$category,$unit]);$item=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO insumo_custo(insumo_id,custo_unitario,vigencia_inicio,usuario_id) VALUES(?,'12.5000','2025-01-01',?)")->execute([$item,$admin]);
    $p->prepare("INSERT INTO insumo_parametro_reposicao(insumo_id,estoque_minimo,dias_seguranca,prazo_reposicao_dias,janela_analise_dias,vigencia_inicio,usuario_id) VALUES(?,'5.0000',7,15,30,'2025-01-01',?)")->execute([$item,$admin]);
    $key=bin2hex(random_bytes(24));$m3=new MovimentacaoService($p,$policy);$f=$m3->form($admin,$item,$key);$m3->entry($admin,['_versao'=>$f['version'],'insumo_id'=>(string)$item,'confirmar'=>'1','quantidade'=>'1000','ocorrencia'=>$f['localNow'],'documento'=>'M8-ENTRADA-SINTETICA'],$key);
    $params=new ParametroConsumoService($p,$policy);$params->save($admin,$item,m5ParameterInput($params,$admin,$item,$key,['unidade_fator'=>'TS8/ave (sintético)']),$key);
    $prod=new ProducaoService($p,$policy);$production=$prod->save($supervisor,m5ProductionInput($prod,$supervisor,$key,['identificacao'=>'M8-LOTE-SINTETICO']),$key);$f=$prod->detail($manager,$production,$key);$prod->confirm($manager,$production,['_versao'=>$f['version'],'confirmar'=>'1'],$key);
    $iv=new InventarioService($p,$policy);$inventory=$iv->open($admin,m4OpenInput($iv,$admin,$key,['insumos'=>[(string)$item]]),$key);
    for($i=0;$i<2;$i++){$f=$iv->countForm($admin,$inventory,$key);$iv->count($admin,$inventory,['_versao'=>$f['version'],'contagens'=>[(string)$f['items'][0]['id']=>['quantidade'=>'998.0000','observacao'=>'Recontagem sintética M8']]],$key);}
    $f=$iv->closeForm($admin,$inventory,$key);$iv->close($admin,$inventory,['_versao'=>$f['version'],'confirmar'=>'1'],$key);
    $div=(int)$p->query('SELECT id FROM divergencia WHERE inventario_item_id IN(SELECT id FROM inventario_item WHERE inventario_id='.$inventory.')')->fetchColumn();
    $p->exec("INSERT INTO causa_divergencia(nome,ativo) VALUES('Causa exclusivamente sintética M8',1)");$cause=(int)$p->lastInsertId();
    $adj=new AjusteService($p,$policy);$f=$adj->newForm($admin,$div,$item,$key);$adj->request($admin,['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>(string)$div,'insumo_id'=>(string)$item,'quantidade'=>'-0.5000','causa_divergencia_id'=>(string)$cause,'motivo'=>'Solicitação exclusivamente sintética M8','confirmar'=>'1'],$key);
    $s=new RelatorioService($p,$policy);$today=Cogran\Services\DadosConsumo::today();$period=['data_inicio'=>'2026-11-20','data_fim'=>$today];$book=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
    $cases=['ESTOQUE'=>[],'CRITICO'=>[],'CUSTOS'=>$period,'MOVIMENTACOES'=>$period,'CONSUMO'=>$period+['insumo_id'=>(string)$item,'fonte'=>'INFORMADO_DIRETO'],'INVENTARIOS'=>$period,'DIVERGENCIAS'=>$period,'HISTORICO'=>$period+['entidade'=>'PARAMETROS']];
    foreach($cases as $type=>$filters){$r=$s->emit($admin,$type,$filters);$check(isset($r['total'],$r['columns']),'SQL nativo '.$type);}
    foreach(['CONTAGENS','AJUSTES','ITENS'] as $detail){$r=$s->emit($auditor,'INVENTARIOS',$period+['detalhe'=>$detail]);$check($r['total']===($detail==='CONTAGENS'?2:1),'Inventário nativo '.$detail);}
    foreach(['MOVIMENTACOES','AJUSTES','PARAMETROS','IMPORTACOES'] as $entity)$check(isset($s->emit($auditor,'HISTORICO',$period+['entidade'=>$entity])['rows']),'Histórico nativo '.$entity);
    $r=$s->emit($admin,'CONSUMO',$period+['insumo_id'=>(string)$item,'fonte'=>'INFORMADO_DIRETO']);$check($r['summary']['Estimado']['TS8']==='1.5000'&&$r['summary']['Efetivo']['TS8']===null,'CE nativo e efetivo ausente não vira zero');
    $r=$s->emit($admin,'CUSTOS',$period);$check($r['rows'][0]['custo_consumo']==='18.7500','Custo do consumo exato');
    $check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$book,'Consultas nativas preservam livro');
    $r=$s->emit($auditor,'HISTORICO',['data_inicio'=>'2025-01-01','data_fim'=>'2025-01-01','entidade'=>'PARAMETROS']);$check($r['total']===2,'Versões de custo/reposição com vigência civil exata');
    $open=$iv->open($admin,m4OpenInput($iv,$admin,$key,['insumos'=>[(string)$item]]),$key);$r=$s->emit($auditor,'INVENTARIOS',$period+['inventario_id'=>(string)$open]);$check($r['rows'][0]['saldo_virtual_corte']===null&&$r['rows'][0]['valor_divergencia']===null,'Contagem cega não expõe virtual/valor pelo relatório');
    $p->prepare("INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES('M8-DECIMAL-SINTETICO','Precisão exclusivamente sintética',?,?,1,'2025-01-01')")->execute([$category,$unit]);$big=(int)$p->lastInsertId();$p->prepare("INSERT INTO insumo_custo(insumo_id,custo_unitario,vigencia_inicio,usuario_id) VALUES(?,'1.0000','2025-01-01',?)")->execute([$big,$admin]);
    $f=$m3->form($admin,$big,$key);$m3->entry($admin,['_versao'=>$f['version'],'insumo_id'=>(string)$big,'confirmar'=>'1','quantidade'=>'99999999999.9999','ocorrencia'=>$f['localNow'],'documento'=>'M8-DECIMAL-SEM-FLOAT'],$key);
    $r=$s->emit($admin,'ESTOQUE',['insumo_id'=>(string)$big]);$check($r['rows'][0]['saldo']==='99999999999.9999'&&$r['rows'][0]['valor_estoque']==='99999999999.9999','DECIMAL15,4 preservado sem float');
    $book=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
    foreach(['CSV','XLSX'] as $format)$check(strlen($s->emit($admin,'MOVIMENTACOES',$period,'EXPORTACAO',$format)['bytes'])>100,'Exportação nativa '.$format);
    $selects=(int)$p->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch()['Value'];$started=microtime(true);$s->emit($admin,'ESTOQUE',[]);$queries=(int)$p->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch()['Value']-$selects;$check($queries<50,'Consultas em lote sem N+1 de aplicação');echo 'M8 consulta sintética: '.$queries.' SELECTs / '.number_format((microtime(true)-$started)*1000,2,'.','').'ms.',PHP_EOL;
    $beforeAudit=(int)$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();$p->exec("CREATE TRIGGER m8_falha BEFORE INSERT ON auditoria FOR EACH ROW BEGIN IF NEW.acao='RELATORIO_EMITIDO' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintética M8'; END IF; END");
    $rejected=false;try{$s->emit($admin,'ESTOQUE',[]);}catch(Throwable $e){$rejected=true;}$p->exec('DROP TRIGGER m8_falha');$check($rejected&&(int)$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn()===$beforeAudit,'Falha de auditoria impede entrega e reverte emissão');
    $b=$dir.'/barrier-m8-'.bin2hex(random_bytes(8));mkdir($b);file_put_contents($b.'/context.json',json_encode(['actor'=>$admin,'item'=>$item],JSON_THROW_ON_ERROR));
    foreach(['A','B'] as $worker){$c=proc_open([PHP_BINARY,__FILE__,'--port='.$o['port'],'--datadir='.$dir,'--worker='.$worker,'--context='.$b],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$b.'/worker-'.$worker.'.err','a']],$pipes,$root,null,['bypass_shell'=>true]);fclose($pipes[0]);$children[]=$c;}
    m8Wait($b,['ready-A','ready-B']);$p->beginTransaction();$p->query("SELECT id FROM cargo WHERE nome='Administrador' FOR UPDATE")->fetchAll();file_put_contents($b.'/go','ok');
    $observer=m4Sandbox($o);$waiting=false;$until=microtime(true)+5;do{$waiting=(int)$observer->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE COMMAND='Execute' AND INFO LIKE 'SELECT id FROM cargo WHERE nome=%FOR UPDATE'")->fetchColumn()>=2;if(!$waiting)usleep(50000);}while(!$waiting&&microtime(true)<$until);
    $check($waiting,'Dois emissores aguardam lock SQL real');$yesterday=(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');$p->prepare('UPDATE insumo_custo SET vigencia_fim=? WHERE insumo_id=?')->execute([$yesterday,$item]);$p->prepare("INSERT INTO insumo_custo(insumo_id,custo_unitario,vigencia_inicio,usuario_id) VALUES(?,'20.0000',?,?)")->execute([$item,$today,$admin]);$p->commit();m8Wait($b,['result-A','result-B']);
    $results=[];foreach(['A','B'] as $worker)$results[]=json_decode(file_get_contents($b.'/result-'.$worker),true,32,JSON_THROW_ON_ERROR);
    $check($results[0]===$results[1]&&$results[0]['saldo']==='998.5000'&&$results[0]['valor']==='19970.0000','Emissões coerentes após escrita concorrente de custo');
    foreach($children as $c)proc_close($c);$children=[];$check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$book,'Concorrência de relatórios não altera estoque');
    echo 'M8 corrida nativa: '.json_encode($results),PHP_EOL;echo "M8 MariaDB10.4.32: $checks verificações aprovadas; SQL nativo, atomicidade e concorrência isolados.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,'M8 MariaDB FALHA: '.get_class($e).': '.$e->getMessage().' em '.basename($e->getFile()).':'.$e->getLine()."\n");foreach(array_slice($e->getTrace(),0,5) as $frame)fwrite(STDERR,($frame['class']??'').($frame['type']??'').$frame['function'].':'.($frame['line']??0)."\n");}
finally{if($p instanceof PDO&&$p->inTransaction())$p->rollBack();foreach($children as $c)if(is_resource($c)){if(proc_get_status($c)['running'])proc_terminate($c);proc_close($c);}$p=null;}
exit($failed);
