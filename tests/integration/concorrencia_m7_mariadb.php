<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../support/mariadb_m4.php';
use Cogran\Services\{AlertaService,IndicadorService,MovimentacaoService};
$o=getopt('',['port:','datadir:','worker:','context:']);$p=null;$children=[];$checks=0;$failed=0;
$check=static function(bool $ok,string $why)use(&$checks){if(!$ok)throw new RuntimeException($why);$checks++;};
function m7Wait(string $dir,array $files): void {$until=microtime(true)+20;do{clearstatcache();$ok=true;foreach($files as $f)if(!is_file($dir.'/'.$f))$ok=false;if($ok)return;usleep(20000);}while(microtime(true)<$until);throw new RuntimeException('Barreira M7 expirou.');}
function m7ReadSql(PDO $p,string $file): void {foreach(InstalacaoNova::statements(file_get_contents($file)) as $sql){$sql=trim($sql);if($sql==='')continue;if(!preg_match('/\ASELECT\s/i',$sql))throw new RuntimeException('Verificador deve ser somente SELECT.');$s=$p->query($sql);$s->fetchAll();$s->closeCursor();}}
try{
    $p=m4Sandbox($o,isset($o['worker']));$root=dirname(__DIR__,2);$dir=realpath($o['datadir']);$policy=require $root.'/config/auth.php';
    if(isset($o['worker'])){
        $b=realpath($o['context']??'');$worker=$o['worker'];if(!$b||strcasecmp(dirname($b),$dir)!==0||!preg_match('/\Abarrier-m7-[a-f0-9]{16}\z/',basename($b))||!in_array($worker,['A','B'],true))throw new RuntimeException('Worker fora do isolado.');
        $ctx=json_decode(file_get_contents($b.'/context.json'),true,32,JSON_THROW_ON_ERROR);file_put_contents($b.'/ready-'.$worker,'ok');m7Wait($b,['go']);
        $s=new AlertaService($p,$policy);$result=$ctx['mode']==='evaluate'?$s->daily():$s->recognize($ctx['actor'],$ctx['alert']);file_put_contents($b.'/result-'.$worker,json_encode($result,JSON_THROW_ON_ERROR));exit(0);
    }
    instalarBancoIsolado($p,'cogran_m4_teste');
    $old=$p->query('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME')->fetchAll();
    $p->prepare("INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) SELECT 'Pessoa sintética M7','m7-sintetico',?,id,1,0,UTC_TIMESTAMP() FROM cargo WHERE nome='Administrador'")->execute([password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);$actor=(int)$p->lastInsertId();$service=new AlertaService($p,$policy);
    // Ausência ou definição errada do índice não pode habilitar mutação.
    $p->exec('DROP INDEX uk_m7_alerta_ativo ON alerta');
    $refused=false;try{$service->evaluate($actor);}catch(RuntimeException $e){$refused=$e->getCode()===503;}$check($refused,'Gestão bloqueada sem índice de unicidade');
    $p->exec('CREATE INDEX uk_m7_alerta_ativo ON alerta(chave_ativa)');
    $refused=false;try{$service->evaluate($actor);}catch(RuntimeException $e){$refused=$e->getCode()===503;}$check($refused,'Índice sem unicidade não é aceito');
    $p->exec('DROP INDEX uk_m7_alerta_ativo ON alerta');$p->exec('CREATE UNIQUE INDEX uk_m7_alerta_ativo ON alerta(chave_ativa)');
    m7ReadSql($p,$root.'/database/verificacoes/estrutura.sql');$check(true,'Verificador estrutural SELECT compatível');
    m7ReadSql($p,$root.'/database/verificacoes/integridade.sql');$check(true,'Verificador de integridade SELECT compatível');
    $check((new Cogran\Repositories\AlertaRepository($p))->ready(),'Estrutura completa habilita gestão');
    $check($old===$p->query('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME')->fetchAll(),'Preserva todos os triggers anteriores');
    $check((int)$p->query('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')->fetchColumn()===70,'FK adicional produção, anteriores preservadas');
    $p->exec("INSERT INTO categoria(nome,ativo) VALUES('Categoria sintética M7',1)");$category=(int)$p->lastInsertId();$p->exec("INSERT INTO unidade_medida(sigla,nome,casas_decimais,ativo) VALUES('TS7','Unidade sintética M7',4,1)");$unit=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES('M7-TESTE','Material sintético M7',?,?,1,'2025-01-01')")->execute([$category,$unit]);$item=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO insumo_parametro_reposicao(insumo_id,estoque_minimo,dias_seguranca,prazo_reposicao_dias,janela_analise_dias,vigencia_inicio,usuario_id) VALUES(?,'0',7,15,30,'2025-01-01',?)")->execute([$item,$actor]);
    $m3=new MovimentacaoService($p,$policy);$key=bin2hex(random_bytes(16));$f=$m3->form($actor,$item,$key);$m3->entry($actor,['_versao'=>$f['version'],'insumo_id'=>(string)$item,'confirmar'=>'1','quantidade'=>'200','ocorrencia'=>$f['localNow'],'documento'=>'M7-BASE-SINTETICA'],$key);
    $p->prepare("UPDATE insumo_parametro_reposicao SET estoque_minimo='1000' WHERE insumo_id=?")->execute([$item]);
    $race=static function(string $mode,int $alert=0)use(&$children,$p,$o,$dir,$actor,$check){$b=$dir.'/barrier-m7-'.bin2hex(random_bytes(8));mkdir($b);file_put_contents($b.'/context.json',json_encode(compact('mode','alert','actor'),JSON_THROW_ON_ERROR));
        foreach(['A','B'] as $worker){$c=proc_open([PHP_BINARY,__FILE__,'--port='.$o['port'],'--datadir='.$dir,'--worker='.$worker,'--context='.$b],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$b.'/worker-'.$worker.'.err','a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($c))throw new RuntimeException('Worker indisponível');fclose($pipes[0]);$children[]=$c;}
        m7Wait($b,['ready-A','ready-B']);$p->beginTransaction();$p->query("SELECT id FROM cargo WHERE nome='Administrador' FOR UPDATE")->fetchAll();file_put_contents($b.'/go','ok');$observer=m4Sandbox($o);$waiting=false;$until=microtime(true)+5;
        do{$waiting=(int)$observer->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE COMMAND='Execute' AND INFO LIKE 'SELECT id FROM cargo WHERE nome=%FOR UPDATE'")->fetchColumn()>=2;if(!$waiting)usleep(50000);}while(!$waiting&&microtime(true)<$until);
        $check($waiting,'Dois workers em espera SQL real: '.$mode);$check(!is_file($b.'/result-A')&&!is_file($b.'/result-B'),'Barreira impede conclusão');$p->commit();m7Wait($b,['result-A','result-B']);$r=[];foreach(['A','B'] as $worker)$r[]=json_decode(file_get_contents($b.'/result-'.$worker),true,32,JSON_THROW_ON_ERROR);foreach($children as $c)proc_close($c);$children=[];echo 'M7 corrida '.$mode.': '.json_encode($r),PHP_EOL;return $r;};
    $r=$race('evaluate');$check(array_sum(array_column($r,'novos'))===1,'Uma geração para duas avaliações');$alert=(int)$p->query("SELECT id FROM alerta WHERE tipo='ESTOQUE_CRITICO' AND situacao='ATIVO'")->fetchColumn();
    $check($alert>0,'Alerta crítico gerado');$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='ALERTA_GERADO' AND usuario_id IS NULL AND origem='ROTINA_INTERNA'")->fetchColumn()===1,'Rotina sem sessão/administrador fictício');
    $r=$race('recognize',$alert);$check(count(array_filter(array_column($r,'alterado')))===1,'Reconhecimento único');$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='ALERTA_RECONHECIDO'")->fetchColumn()===1,'Uma auditoria de reconhecimento');
    $duplicate=false;try{$p->prepare("INSERT INTO alerta(tipo,situacao,data_hora_inicio,insumo_id) VALUES('ESTOQUE_CRITICO','ATIVO',UTC_TIMESTAMP(),?)")->execute([$item]);}catch(PDOException $e){$duplicate=(int)($e->errorInfo[1]??0)===1062;}$check($duplicate,'UNIQUE bloqueia duplicata SQL direta no descartável');
    $f=$m3->form($actor,$item,$key);$id=$m3->entry($actor,['_versao'=>$f['version'],'insumo_id'=>(string)$item,'confirmar'=>'1','quantidade'=>'1000','ocorrencia'=>$f['localNow'],'documento'=>'M7-NORMALIZACAO'],$key);
    $check($p->query('SELECT situacao FROM alerta WHERE id='.$alert)->fetchColumn()==='ENCERRADO','Movimentação fecha automaticamente condição resolvida');
    $check((int)$p->query('SELECT insumo_id FROM movimentacao WHERE id='.$id)->fetchColumn()===$item,'Hook não altera ID retornado da movimentação');
    $book=$p->query('SELECT id,saldo_posterior FROM movimentacao ORDER BY id')->fetchAll();
    $p->exec("CREATE TRIGGER m7_falha BEFORE INSERT ON auditoria FOR EACH ROW BEGIN IF NEW.acao='ALERTA_GERADO' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintética M7'; END IF; END");
    $p->prepare("UPDATE insumo_parametro_reposicao SET estoque_minimo='5000' WHERE insumo_id=?")->execute([$item]);$f=$m3->form($actor,$item,$key);$failedAtomic=false;try{$m3->entry($actor,['_versao'=>$f['version'],'insumo_id'=>(string)$item,'confirmar'=>'1','quantidade'=>'1','ocorrencia'=>$f['localNow'],'documento'=>'M7-ROLLBACK'],$key);}catch(Throwable $e){$failedAtomic=true;}$p->exec('DROP TRIGGER m7_falha');
    $check($failedAtomic&&$p->query('SELECT id,saldo_posterior FROM movimentacao ORDER BY id')->fetchAll()===$book,'Falha de auditoria reverte movimento/alerta na mesma transação');
    $start=microtime(true);$before=$p->query('SELECT COUNT(*) FROM alerta')->fetchColumn();$d=(new IndicadorService($p,$policy))->dashboard($actor,[]);$elapsed=microtime(true)-$start;
    $check($p->query('SELECT COUNT(*) FROM alerta')->fetchColumn()===$before,'GET de indicadores não avalia condições');
    $check(count($d['items'])===1&&$d['items'][0]['saldo']==='1200.0000','Saldo nativo preciso/preservado');
    $insert=$p->prepare("INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES(?,?,?, ?,1,'2025-01-01')");for($i=0;$i<300;$i++)$insert->execute(['M7-CARGA-'.$i,'Carga exclusivamente sintética '.$i,$category,$unit]);
    $selects=(int)$p->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch()['Value'];$t=microtime(true);$d=(new IndicadorService($p,$policy))->dashboard($actor,[]);$bulk=microtime(true)-$t;$queries=(int)$p->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch()['Value']-$selects;
    $check(count($d['items'])===301,'Carga de301 insumos nativos');$check($queries<50,'Consultas em lote, sem N+1 por insumo');$check($bulk<5,'Amostra de consulta termina em menos de5s no isolado');
    $check($p->query('SELECT COUNT(*) FROM alerta')->fetchColumn()===$before,'Carga de consulta não gera alertas');
    verificarDiagnosticosIsolados($p,$check);
    echo "M7 MariaDB10.4.32: $checks verificações aprovadas, duas corridas reais; consulta1 insumo ".number_format($elapsed*1000,2,'.','')."ms;301 insumos ".number_format($bulk*1000,2,'.','')."ms/$queries SELECTs; pico ".memory_get_peak_usage(true)." bytes.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,'M7 MariaDB FALHA: '.get_class($e).': '.$e->getMessage()."\n");}
finally{if($p instanceof PDO&&$p->inTransaction())$p->rollBack();foreach($children as $c)if(is_resource($c)){if(proc_get_status($c)['running'])proc_terminate($c);proc_close($c);}$p=null;}
exit($failed);
