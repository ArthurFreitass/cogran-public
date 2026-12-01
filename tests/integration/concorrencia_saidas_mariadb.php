<?php
declare(strict_types=1);
// Somente instância MariaDB descartável com datadir exclusivo sob TEMP.
// Não carrega config/database.php. Recusa porta 3306 e qualquer datadir diferente.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/Core/Autoload.php';
require __DIR__.'/../support/banco_isolado.php';
use Cogran\Services\{MovimentacaoService,InsumoService,PossivelDuplicidadeException};
function conectarSandboxRF017(array $options,bool $database=false): PDO
{
    $port=$options['port']??'';$dir=$options['datadir']??'';$real=is_string($dir)?realpath($dir):false;$temp=realpath(sys_get_temp_dir());
    if(!is_string($port)||!ctype_digit($port)||(int)$port<1024||(int)$port>65535||(int)$port===3306||!$real||!$temp||strcasecmp(dirname($real),$temp)!==0||!str_starts_with(basename($real),'cogran-rf017-'))throw new RuntimeException('Sandbox não identificado.');
    $pdo=new PDO('mysql:host=127.0.0.1;port='.$port.';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3]);
    $identity=$pdo->query('SELECT @@port porta,@@datadir diretorio,VERSION() versao')->fetch();
    if((int)$identity['porta']!==(int)$port||strcasecmp((string)realpath($identity['diretorio']),$real)!==0||!str_contains($identity['versao'],'MariaDB'))throw new RuntimeException('Servidor isolado não confirmado.');
    if($database){$pdo->exec('USE cogran_rf017_teste');if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='cogran_rf017_teste')throw new RuntimeException('Base de teste não confirmada.');}
    return $pdo;
}
function executarSQLSandboxRF017(PDO $p,string $sql): void
{
    $delimiter=';';$buffer='';
    foreach(preg_split('/\R/',$sql) as $line){
        if(preg_match('/^\s*DELIMITER\s+(\S+)/i',$line,$m)){$delimiter=$m[1];continue;}
        if(trim($line)===''||str_starts_with(ltrim($line),'--'))continue;
        $buffer.=$line."\n";
        if(str_ends_with(rtrim($buffer),$delimiter)){$statement=substr(rtrim($buffer),0,-strlen($delimiter));$p->exec($statement);$buffer='';}
    }
    if(trim($buffer)!=='')throw new RuntimeException('Script de teste incompleto.');
}
$options=getopt('',['port:','datadir:','worker:','barrier:']);$children=[];$count=0;$p=null;$failed=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok)throw new RuntimeException($label);$count++;};
try{
    $p=conectarSandboxRF017($options,isset($options['worker']));$policy=require dirname(__DIR__,2).'/config/auth.php';$key='chave-sintetica-concorrencia';
    if(isset($options['worker'])){
        $name=$options['worker'];$barrier=$options['barrier']??'';
        if(!in_array($name,['A','B'],true)||dirname((string)realpath($barrier))!==realpath($options['datadir'])||!str_starts_with(basename($barrier),'barrier-'))throw new RuntimeException('Barreira inválida.');
        $context=json_decode(file_get_contents($barrier.'/context.json'),true,512,JSON_THROW_ON_ERROR);$service=new MovimentacaoService($p,$policy);$f=$service->form(1,$context['item'],$key,'SAIDA');
        $input=['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$context['item'],'quantidade'=>'4','motivo_movimentacao_id'=>(string)$context['reason'],'documento'=>'RACE-'.$name,'ocorrencia'=>$f['localNow']];
        file_put_contents($barrier.'/ready-'.$name,'ready');$deadline=microtime(true)+20;while(!is_file($barrier.'/go')){if(microtime(true)>$deadline)throw new RuntimeException('Barreira expirou.');clearstatcache();usleep(20000);}file_put_contents($barrier.'/started-'.$name,'started');
        try{$id=$service->exit(1,$input,$key);$result=['status'=>'sucesso','id'=>$id];}catch(\Cogran\Services\ConflitoEdicaoException $e){$result=['status'=>'409'];}
        file_put_contents($barrier.'/result-'.$name,json_encode($result,JSON_THROW_ON_ERROR));exit(0);
    }
    $check((int)$p->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='cogran_rf017_teste'")->fetchColumn()===0,'Somente base de teste nova');
    instalarBancoIsolado($p,'cogran_rf017_teste');
    $check((int)$p->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'FKs ativas no schema final');
    $p->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,1,1,0,?)')->execute(['Pessoa sintética','sandbox-rf017',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),gmdate('Y-m-d H:i:s')]);
    $p->exec("INSERT INTO categoria(nome) VALUES('Categoria sintética');INSERT INTO unidade_medida(sigla,nome,casas_decimais) VALUES('TST','Unidade sintética',2)");
    $type=(int)$p->query("SELECT id FROM tipo_movimentacao WHERE codigo='SAIDA'")->fetchColumn();$p->prepare('INSERT INTO motivo_movimentacao(tipo_movimentacao_id,nome,ativo) VALUES(?,?,1)')->execute([$type,'Retirada fictícia do sandbox']);$reason=(int)$p->lastInsertId();
    $creator=new InsumoService($p,$policy);$f=$creator->form(1,$key);$item=$creator->create(1,['_versao'=>$f['version'],'confirmar'=>'1','codigo'=>'SANDBOX-SAIDA','nome'=>'Material sintético','categoria_id'=>'1','unidade_medida_id'=>'1','custo_unitario'=>'10','saldo_inicial'=>'5'],$key)['id'];
    $barrier=realpath($options['datadir']).DIRECTORY_SEPARATOR.'barrier-'.bin2hex(random_bytes(4));if(!mkdir($barrier))throw new RuntimeException('Barreira indisponível.');file_put_contents($barrier.'/context.json',json_encode(['item'=>$item,'reason'=>$reason],JSON_THROW_ON_ERROR));
    $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    foreach(['A','B'] as $name){$pipes=[];$child=proc_open([PHP_BINARY,__FILE__,'--port='.$options['port'],'--datadir='.$options['datadir'],'--worker='.$name,'--barrier='.$barrier],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($child))throw new RuntimeException('Worker indisponível.');fclose($pipes[0]);$children[]=$child;}
    $deadline=microtime(true)+20;while(!is_file($barrier.'/ready-A')||!is_file($barrier.'/ready-B')){if(microtime(true)>$deadline)throw new RuntimeException('Workers não prepararam formulários.');clearstatcache();usleep(20000);}
    $p->beginTransaction();$lock=$p->prepare('SELECT id FROM insumo WHERE id=? FOR UPDATE');$lock->execute([$item]);$connection=(int)$p->query('SELECT CONNECTION_ID()')->fetchColumn();file_put_contents($barrier.'/go','go');
    $observer=conectarSandboxRF017($options,true);$waiting=false;$deadline=microtime(true)+15;$began=microtime(true);$source='INNODB_LOCK_WAITS';
    do{$waiting=(int)$observer->query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX b ON b.trx_id=w.blocking_trx_id WHERE b.trx_mysql_thread_id='.(int)$connection)->fetchColumn()>0;
        if(!$waiting&&microtime(true)-$began>=0.5){$waiting=(int)$observer->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE COMMAND='Execute' AND INFO='SELECT id,codigo,nome,unidade_medida_id,ativo FROM insumo WHERE id=? FOR UPDATE'")->fetchColumn()>0;if($waiting)$source='PROCESSLIST+barreira';}
        if(!$waiting)usleep(50000);}while(!$waiting&&microtime(true)<$deadline);
    echo 'Observação RF017 isolada: '.$source."; verificar conclusão somente após commit.\n";
    if(!$waiting)echo json_encode(['diagnostico_isolado'=>['parent'=>$connection,'locked_rows'=>$lock->rowCount(),'started_A'=>is_file($barrier.'/started-A'),'started_B'=>is_file($barrier.'/started-B'),'trx'=>$observer->query('SELECT trx_state,trx_mysql_thread_id,trx_query FROM information_schema.INNODB_TRX')->fetchAll(),'waits'=>$observer->query('SELECT * FROM information_schema.INNODB_LOCK_WAITS')->fetchAll()]],JSON_UNESCAPED_UNICODE)."\n";
    $check($waiting,'Espera de lock InnoDB da linha insumo observada');$check(!is_file($barrier.'/result-A')&&!is_file($barrier.'/result-B'),'Nenhuma saída conclui enquanto insumo bloqueado');$p->commit();
    $deadline=microtime(true)+20;while(!is_file($barrier.'/result-A')||!is_file($barrier.'/result-B')){if(microtime(true)>$deadline)throw new RuntimeException('Workers não concluíram.');clearstatcache();usleep(20000);}
    $a=json_decode(file_get_contents($barrier.'/result-A'),true);$b=json_decode(file_get_contents($barrier.'/result-B'),true);$statuses=[$a['status'],$b['status']];sort($statuses);$check($statuses===['409','sucesso'],'Uma saída confirma e a outra recebe 409');
    $service=new MovimentacaoService($p,$policy);$check($service->form(1,$item,$key,'SAIDA')['selected']['saldo']==='1.0000','Saldo 5-4=1, nunca negativo');
    $check((int)$p->query("SELECT COUNT(*) FROM movimentacao WHERE sinal=-1")->fetchColumn()===1,'Uma única saída persistida');$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='SAIDA_REGISTRADA'")->fetchColumn()===1,'Uma auditoria de saída');
    $payload=static function(string $amount,string $document)use($service,$item,$reason,$key):array{$f=$service->form(1,$item,$key,'SAIDA');return ['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$item,'quantidade'=>$amount,'motivo_movimentacao_id'=>(string)$reason,'documento'=>$document,'ocorrencia'=>$f['localNow']];};
    $caught=false;try{$service->exit(1,$payload('4','FRESH'),$key);}catch(InvalidArgumentException $e){$caught=true;}$check($caught,'Após reabrir, saldo insuficiente bloqueia');
    $p->exec("CREATE TRIGGER rf017_falha_auditoria BEFORE INSERT ON auditoria FOR EACH ROW BEGIN IF NEW.acao='SAIDA_REGISTRADA' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintética'; END IF; END");
    $before=(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn();$caught=false;try{$service->exit(1,$payload('0.50','ROLLBACK'),$key);}catch(PDOException $e){$caught=true;}$check($caught,'Falha nativa de auditoria exercitada');$check((int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$before&&$service->form(1,$item,$key,'SAIDA')['selected']['saldo']==='1.0000','Rollback InnoDB remove saída não auditada');$p->exec('DROP TRIGGER rf017_falha_auditoria');
    $first=$service->exit(1,$payload('0.25','INTENCIONAL'),$key);$proposal=$payload('0.25','INTENCIONAL-NOVA');$warning=null;try{$service->exit(1,$proposal,$key);}catch(PossivelDuplicidadeException $e){$warning=$e;}$check($warning!==null,'Aviso de duplicidade em DECIMAL nativo');
    $service->exit(1,$proposal+['confirmar_semelhante'=>'1','_duplicidade'=>$warning->confirmation['token'],'_expira_duplicidade'=>$warning->confirmation['expires'],'justificativa_duplicidade'=>'Nova retirada sintética intencional'],$key);$check($service->form(1,$item,$key,'SAIDA')['selected']['saldo']==='0.5000','Confirmação semelhante nativa preserva saldo exato');
    foreach(['UPDATE movimentacao SET quantidade=99 WHERE id='.(int)$first,'DELETE FROM movimentacao WHERE id='.(int)$first] as $sql){$caught=false;try{$p->exec($sql);}catch(PDOException $e){$caught=true;}$check($caught,'Trigger nativo preserva histórico');}
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='DUPLICIDADE_CONFIRMADA'")->fetchColumn()===1,'Confirmação nativa auditada');
    echo "RF017 MariaDB isolado: $count verificações aprovadas; duas conexões concorrentes, espera de lock, um sucesso/409, rollback e triggers reais; nunca banco principal.\n";
}catch(Throwable $e){if(isset($options['worker'],$barrier)&&is_dir($barrier))file_put_contents($barrier.'/result-'.$options['worker'],json_encode(['status'=>'erro','classe'=>get_class($e),'sqlstate'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'driver'=>$e instanceof PDOException?($e->errorInfo[1]??null):null]));fwrite(STDERR,'RF017 MariaDB isolado: FALHA '.get_class($e).($e instanceof RuntimeException?': '.$e->getMessage():'')."\n");$failed=1;}
finally{if($p instanceof PDO&&$p->inTransaction())$p->rollBack();foreach($children as $child)if(is_resource($child)){if(proc_get_status($child)['running'])proc_terminate($child);proc_close($child);}}
exit($failed);
