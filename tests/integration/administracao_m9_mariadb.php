<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../support/mariadb_m4.php';
use Cogran\Services\{ParametroGlobalService,ParametroGlobalRuntime,AuditoriaService,ConflitoEdicaoException,AutenticacaoService,AlertaService};
$o=getopt('',['port:','datadir:','worker:','context:']);$p=null;$children=[];$n=$failed=0;
$check=static function(bool $v,string $why)use(&$n):void{if(!$v)throw new RuntimeException($why);$n++;};
function m9Wait(string $dir,array $files): void{$end=microtime(true)+20;do{clearstatcache();$ready=true;foreach($files as $f)if(!is_file($dir.'/'.$f))$ready=false;if($ready)return;usleep(20000);}while(microtime(true)<$end);throw new RuntimeException('Barreira M9 expirou.');}
function m9Source(string $file,string $dir,string $port): array
{
    if(!ctype_digit($port)||(int)$port===3306||!is_file($file))throw new RuntimeException('Cliente SQL fora do isolado.');
    $command=[dirname(PHP_BINARY,2).'/mysql/bin/mysql.exe','--no-defaults','--protocol=TCP','--host=127.0.0.1','--port='.$port,'--user=root','--database=cogran_m4_teste','--default-character-set=utf8mb4','--batch','--skip-reconnect','--execute=SOURCE '.str_replace('\\','/',$file),'--abort-source-on-error'];
    $child=proc_open($command,[0=>['pipe','r'],1=>['file',$dir.'/m9-client.out','w'],2=>['file',$dir.'/m9-client.err','w']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($child))throw new RuntimeException('Cliente SQL não iniciou.');fclose($pipes[0]);$exit=proc_close($child);return [$exit,file_get_contents($dir.'/m9-client.out'),file_get_contents($dir.'/m9-client.err')];
}
try{
    $p=m4Sandbox($o,isset($o['worker']));$dir=realpath($o['datadir']);$root=dirname(__DIR__,2);$policy=require $root.'/config/auth.php';
    if(isset($o['worker'])){
        $barrier=realpath($o['context']??'');if(!$barrier||strcasecmp(dirname($barrier),$dir)!==0||!preg_match('/\Abarrier-m9-[a-f0-9]{16}\z/',basename($barrier))||!in_array($o['worker'],['A','B'],true))throw new RuntimeException('Worker fora do isolado.');
        $c=json_decode(file_get_contents($barrier.'/context.json'),true,16,JSON_THROW_ON_ERROR);file_put_contents($barrier.'/ready-'.$o['worker'],'ok');m9Wait($barrier,['go']);
        try{$r=(new ParametroGlobalService($p,$policy))->save($c['actor'],'dias_seguranca',['_versao'=>$c['version'],'valor'=>$o['worker']==='A'?'12':'13','motivo'=>'Concorrência exclusivamente sintética M9','confirmar'=>'1'],$c['key']);$result=['status'=>'salvo','changed'=>$r['changed']];}catch(ConflitoEdicaoException $e){$result=['status'=>'conflito'];}
        file_put_contents($barrier.'/result-'.$o['worker'],json_encode($result,JSON_THROW_ON_ERROR));exit(0);
    }
    instalarBancoIsolado($p,'cogran_m4_teste');
    $actors=[];$password=bin2hex(random_bytes(16));foreach(['Administrador','Gestor de PCP','Visualizador/Auditor'] as $name){$q=$p->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) SELECT ?,?,?,id,1,0,UTC_TIMESTAMP() FROM cargo WHERE nome=?');$q->execute(['Pessoa sintética M9','m9-'.count($actors),password_hash($password,PASSWORD_DEFAULT),$name]);$actors[$name]=(int)$p->lastInsertId();}
    $admin=$actors['Administrador'];$manager=$actors['Gestor de PCP'];$auditor=$actors['Visualizador/Auditor'];$key=bin2hex(random_bytes(32));$s=new ParametroGlobalService($p,$policy);$a=new AuditoriaService($p,$policy);
    $legacyToken=(new AutenticacaoService($p,$policy))->login('m9-0',$password);
    // NULL é uma condição sintética para testar a salvaguarda conservadora.
    $p->prepare('UPDATE sessao SET inatividade_segundos_inicio=NULL WHERE token_hash=?')->execute([hash('sha256',$legacyToken)]);
    $columns=[];foreach($p->query('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll() as $c)$columns[$c['TABLE_NAME']][]=$c['COLUMN_NAME'];
    $original=[];foreach($columns as $table=>$fields)$original[$table]=$p->query('SELECT `'.implode('`,`',$fields).'` FROM `'.$table.'`')->fetchAll();
    $triggers=$p->query('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME')->fetchAll();
    foreach(InstalacaoNova::statements(file_get_contents($root.'/database/verificacoes/estrutura.sql')) as $sql)if(trim($sql)!==''){$rows=$p->query(trim($sql))->fetchAll();$check(is_array($rows),'Pré-verificador SELECT executado');}
    $client=m9Source($root.'/database/verificacoes/estrutura.sql',$dir,$o['port']);$check($client[0]===0,'Estrutura final consultada pelo cliente XAMPP/SOURCE');
    file_put_contents($dir.'/m9-abortar.sql',"SELECT 'M9_ANTES';\nSELECT coluna_inexistente_m9;\nSELECT 'M9_DEPOIS';\n");$client=m9Source($dir.'/m9-abortar.sql',$dir,$o['port']);$check($client[0]!==0&&str_contains($client[1],'M9_ANTES')&&!str_contains($client[1],'M9_DEPOIS'),'Cliente para no primeiro erro, sem force');
    foreach($columns as $table=>$fields)$check($original[$table]===$p->query('SELECT `'.implode('`,`',$fields).'` FROM `'.$table.'`')->fetchAll(),'Verificador preserva campos e registros de '.$table);
    $check($triggers===$p->query('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME')->fetchAll(),'31 definições de triggers idênticas após verificação');
    $check((new Cogran\Repositories\SessaoRepository($p))->snapshotReady(),'Coluna e CHECK M9 reconhecidos');
    $check($p->query('SELECT inatividade_segundos_inicio FROM sessao LIMIT 1')->fetchColumn()===null,'Sessão legada identificada por NULL, sem fotografia inventada');
    $constraintBlocked=false;try{$p->exec('UPDATE sessao SET inatividade_segundos_inicio=59');}catch(PDOException $e){$constraintBlocked=true;}$check($constraintBlocked,'CHECK nativo rejeita prazo inválido');
    $check(count($s->listing($admin)['catalog'])===12,'Catálogo nativo');
    foreach([$manager,$auditor] as $actor){try{$s->listing($actor);throw new RuntimeException('Acesso indevido');}catch(DomainException $e){$check(true,'Administração restrita');}}
    $form=$s->form($admin,'dias_seguranca',$key);$s->save($admin,'dias_seguranca',['_versao'=>$form['version'],'valor'=>'9','motivo'=>'Valor sintético M9','confirmar'=>'1'],$key);
    $check(ParametroGlobalRuntime::values($p)['dias_seguranca']==='9','Vigência nativa');
    $p->exec("UPDATE parametro_global SET vigencia_inicio='2025-01-01 00:00:00' WHERE chave='dias_seguranca'");$form=$s->form($admin,'dias_seguranca',$key);
    $b=$dir.'/barrier-m9-'.bin2hex(random_bytes(8));mkdir($b);file_put_contents($b.'/context.json',json_encode(['actor'=>$admin,'key'=>$key,'version'=>$form['version']],JSON_THROW_ON_ERROR));
    foreach(['A','B'] as $worker){$c=proc_open([PHP_BINARY,__FILE__,'--port='.$o['port'],'--datadir='.$dir,'--worker='.$worker,'--context='.$b],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$b.'/worker-'.$worker.'.err','a']],$pipes,$root,null,['bypass_shell'=>true]);fclose($pipes[0]);$children[]=$c;}
    m9Wait($b,['ready-A','ready-B']);$p->beginTransaction();$p->query("SELECT id FROM cargo WHERE nome='Administrador' FOR UPDATE")->fetchAll();file_put_contents($b.'/go','ok');$observer=m4Sandbox($o);$waiting=false;$end=microtime(true)+5;do{$waiting=(int)$observer->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE COMMAND='Execute' AND INFO LIKE 'SELECT id FROM cargo WHERE nome=%FOR UPDATE'")->fetchColumn()>=2;if(!$waiting)usleep(50000);}while(!$waiting&&microtime(true)<$end);$check($waiting,'Dois escritores aguardam lock real');$p->commit();m9Wait($b,['result-A','result-B']);
    $statuses=[];foreach(['A','B'] as $w)$statuses[]=json_decode(file_get_contents($b.'/result-'.$w),true)['status'];sort($statuses);$check($statuses===['conflito','salvo'],'Um vencedor e um conflito, sem atualização perdida');foreach($children as $child)proc_close($child);$children=[];
    $h=$s->form($admin,'dias_seguranca',$key);$check($h['total']===2&&$h['rows'][1]['valor']==='9'&&$h['rows'][1]['vigencia_fim']===$h['rows'][0]['vigencia_inicio'],'Histórico nativo preservado e semiaberto');$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='PARAMETRO_GLOBAL_ALTERADO'")->fetchColumn()===2,'Uma auditoria por mudança efetiva');
    $before=$p->query('SELECT * FROM parametro_global ORDER BY id')->fetchAll();$p->exec("CREATE TRIGGER m9_falha BEFORE INSERT ON auditoria FOR EACH ROW BEGIN IF NEW.acao='PARAMETRO_GLOBAL_ALTERADO' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintética M9'; END IF; END");$f=$s->form($admin,'retroatividade_dias',$key);$rejected=false;try{$s->save($admin,'retroatividade_dias',['_versao'=>$f['version'],'valor'=>'3','motivo'=>'Rollback sintético','confirmar'=>'1'],$key);}catch(PDOException $e){$rejected=true;}$p->exec('DROP TRIGGER m9_falha');$check($rejected&&$p->query('SELECT * FROM parametro_global ORDER BY id')->fetchAll()===$before,'Falha de auditoria reverte configuração nativa');
    $oldTime=time()-120;$oldAuth=new AutenticacaoService($p,$policy,static fn():int=>$oldTime);$oldToken=$oldAuth->login('m9-0',$password);$f=$s->form($admin,'inatividade_segundos',$key);$s->save($admin,'inatividade_segundos',['_versao'=>$f['version'],'valor'=>'600','motivo'=>'Sessão sintética M9','confirmar'=>'1'],$key);$newTime=time()+1;$newAuth=new AutenticacaoService($p,$policy,static fn():int=>$newTime);$newToken=$newAuth->login('m9-0',$password);
    $future=$newTime+700;$inspector=new AutenticacaoService($p,$policy,static fn():int=>$future);$check($inspector->status($oldToken)!==null,'Sessão prévia conserva prazo de 1800s');$check($inspector->status($newToken)===null,'Nova sessão usa 600s e expira por inatividade');
    $check($inspector->status($legacyToken)!==null,'Sessão legada mantém salvaguarda anterior');
    // Colisão de timestamps produzida somente no cenário sintético; fotos distintas permanecem.
    $p->prepare('UPDATE sessao SET iniciada_em=? WHERE token_hash=?')->execute([gmdate('Y-m-d H:i:s',$newTime),hash('sha256',$oldToken)]);$check($inspector->status($oldToken)!==null,'Mesmo segundo não altera a fotografia de 1800s');
    foreach(['m7_prazo_ajuste_dias'=>'10','m7_prazo_inventario_dias'=>'20'] as $name=>$value){$f=$s->form($admin,$name,$key);$s->save($admin,$name,['_versao'=>$f['version'],'valor'=>$value,'motivo'=>'Prazo sintético M9','confirmar'=>'1'],$key);}
    $settings=(new AlertaService($p,$policy))->settings();$check($settings['m7_prazo_ajuste_dias']['dias']===10&&$settings['m7_prazo_inventario_dias']['dias']===20,'M7 lê as mesmas chaves, sem duplicação');
    $all=$a->listing($auditor,[]);$restricted=$a->listing($manager,[]);$check($all['total']>$restricted['total']&&$restricted['total']===5,'Consulta nativa e escopo PARAMETROS');
    $row=$a->detail($manager,(int)$p->query("SELECT id FROM auditoria WHERE entidade='parametro_global' ORDER BY id DESC LIMIT 1")->fetchColumn());$check($row['after']['values']['valor']==='20','Detalhe nativo seguro');
    foreach(['CSV','XLSX'] as $format)$check(strlen($a->export($manager,[],$format)['bytes'])>100,'Exportação nativa '.$format);
    $before=$p->query('SELECT * FROM auditoria ORDER BY id')->fetchAll();foreach(['UPDATE auditoria SET resultado=\'FALHA\' WHERE id=1','DELETE FROM auditoria WHERE id=1'] as $sql){$blocked=false;try{$p->exec($sql);}catch(PDOException $e){$blocked=true;}$check($blocked,'Trigger preexistente bloqueia mutação');}$check($before===$p->query('SELECT * FROM auditoria ORDER BY id')->fetchAll(),'Eventos anteriores intactos');
    $check((int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===0&& (int)$p->query('SELECT COUNT(*) FROM alerta')->fetchColumn()===0,'Configuração não movimenta estoque nem avalia alertas');
    $check((int)$p->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()")->fetchColumn()===31,'31 triggers preservados pelo esquema final');
    verificarDiagnosticosIsolados($p,$check);
    echo 'M9 corrida real: um salvamento e um conflito; rollback integral; sessões antiga/nova distintas.',PHP_EOL;echo "M9 MariaDB10.4.32: $n verificações aprovadas em instância isolada.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,'M9 MariaDB FALHA: '.get_class($e).': '.$e->getMessage().' em '.basename($e->getFile()).':'.$e->getLine().PHP_EOL);}
finally{if($p instanceof PDO&&$p->inTransaction())$p->rollBack();foreach($children as $c)if(is_resource($c)){if(proc_get_status($c)['running'])proc_terminate($c);proc_close($c);}$p=null;}
exit($failed);
