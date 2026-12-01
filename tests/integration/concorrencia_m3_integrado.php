<?php
declare(strict_types=1);
// Somente instância MariaDB descartável com datadir exclusivo sob TEMP.
// Não carrega config/database.php. Recusa porta 3306 e qualquer datadir diferente.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/Core/Autoload.php';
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

$options=getopt('',['port:','datadir:','worker:','barrier:']);$children=[];$p=null;$count=0;$failed=0;
$check=static function($ok,string $label)use(&$count){if(!$ok)throw new RuntimeException($label);$count++;};
try{
    $p=conectarSandboxRF017($options,true);$policy=require dirname(__DIR__,2).'/config/auth.php';$key='chave-sintetica-m3';
    $s=new \Cogran\Services\MovimentacaoComplementarService($p,$policy);
    $payload=static function(array $ctx,string $kind,string $amount)use($s,$key):array{
        $origin=$ctx['origin']??null;$f=$s->form(1,$kind,$ctx['item'],$origin,$key);
        $v=['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$ctx['item'],'ocorrencia'=>$f['localNow'],'justificativa'=>'Ensaio MariaDB descartável','motivo_movimentacao_id'=>(string)($ctx['reason']??''),'origem_id'=>$origin===null?'':(string)$origin];
        if($kind!=='ESTORNO')$v['quantidade']=$amount;return $v;
    };
    if(isset($options['worker'])){
        $dir=realpath($options['barrier']??'');$name=$options['worker'];
        if(!$dir||dirname($dir)!==realpath($options['datadir'])||!in_array($name,['A','B'],true))throw new RuntimeException('Barreira inválida.');
        $ctx=json_decode(file_get_contents($dir.'/context.json'),true);$kind=$ctx['kinds'][$name];$v=$payload($ctx,$kind,$ctx['amount']);file_put_contents($dir.'/ready-'.$name,'ok');$deadline=microtime(true)+25;
        while(!is_file($dir.'/go')){clearstatcache();if(microtime(true)>$deadline)throw new RuntimeException('Barreira sem liberação.');usleep(20000);}
        try{$id=$s->register(1,$kind,$v,$key);$result=['status'=>'sucesso','id'=>$id];}
        catch(\Cogran\Services\ConflitoEdicaoException $e){$result=['status'=>'409'];}
        catch(InvalidArgumentException $e){$result=['status'=>'422'];}
        file_put_contents($dir.'/result-'.$name,json_encode($result));exit(0);
    }
    $check($p->query('SELECT DATABASE()')->fetchColumn()==='cogran_rf017_teste','Alvo exclusivo isolado');
    $type=(int)$p->query("SELECT id FROM tipo_movimentacao WHERE codigo='PERDA'")->fetchColumn();
    $p->prepare('INSERT INTO motivo_movimentacao(tipo_movimentacao_id,nome,ativo) VALUES(?,?,1)')->execute([$type,'Causa fictícia exclusiva do sandbox M3']);$reason=(int)$p->lastInsertId();
    $create=static function(string $code,string $balance)use($p,$policy,$key):int{
        $c=new \Cogran\Services\InsumoService($p,$policy);$f=$c->form(1,$key);
        return $c->create(1,['_versao'=>$f['version'],'confirmar'=>'1','codigo'=>$code,'nome'=>$code,'categoria_id'=>'1','unidade_medida_id'=>'1','custo_unitario'=>'10','saldo_inicial'=>$balance],$key)['id'];
    };
    foreach(['retiradas','devolucoes','estornos'] as $scenario){
        $item=$create('M3-'.strtoupper($scenario),'5');$origin=null;$kinds=['A'=>'PERDA','B'=>'CONSUMO'];$amount='4';
        if($scenario!=='retiradas'){
            $old=new \Cogran\Services\MovimentacaoService($p,$policy);$f=$old->form(1,$item,$key,'SAIDA');$exitReason=(int)$p->query("SELECT m.id FROM motivo_movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE t.codigo='SAIDA' AND m.ativo=1 LIMIT 1")->fetchColumn();
            $origin=$old->exit(1,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$item,'quantidade'=>'4','motivo_movimentacao_id'=>(string)$exitReason,'documento'=>'ORIGEM-'.$scenario,'ocorrencia'=>$f['localNow']],$key);
            $kinds=['A'=>$scenario==='devolucoes'?'DEVOLUCAO':'ESTORNO','B'=>$scenario==='devolucoes'?'DEVOLUCAO':'ESTORNO'];$amount='3';
        }
        $ctx=['item'=>$item,'origin'=>$origin,'reason'=>$reason,'kinds'=>$kinds,'amount'=>$amount];
        $dir=realpath($options['datadir']).DIRECTORY_SEPARATOR.'barrier-m3-'.bin2hex(random_bytes(4));mkdir($dir);file_put_contents($dir.'/context.json',json_encode($ctx));
        $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';$children=[];
        foreach(['A','B'] as $name){$child=proc_open([PHP_BINARY,__FILE__,'--port='.$options['port'],'--datadir='.$options['datadir'],'--worker='.$name,'--barrier='.$dir],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($child))throw new RuntimeException('Worker indisponível.');fclose($pipes[0]);$children[]=$child;}
        $deadline=microtime(true)+25;while(!is_file($dir.'/ready-A')||!is_file($dir.'/ready-B')){clearstatcache();if(microtime(true)>$deadline)throw new RuntimeException('Workers sem prontidão.');usleep(20000);}
        $p->beginTransaction();$lock=$p->prepare('SELECT id FROM insumo WHERE id=? FOR UPDATE');$lock->execute([$item]);$connection=(int)$p->query('SELECT CONNECTION_ID()')->fetchColumn();file_put_contents($dir.'/go','ok');
        $observer=conectarSandboxRF017($options,true);$deadline=microtime(true)+15;$waiting=false;$began=microtime(true);$source='INNODB_LOCK_WAITS';
        do{$waiting=(int)$observer->query('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX b ON b.trx_id=w.blocking_trx_id WHERE b.trx_mysql_thread_id='.$connection)->fetchColumn()>0;
            if(!$waiting&&microtime(true)-$began>=0.5){$waiting=(int)$observer->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE COMMAND='Execute' AND INFO='SELECT id,codigo,nome,unidade_medida_id,ativo FROM insumo WHERE id=? FOR UPDATE'")->fetchColumn()>0;if($waiting)$source='PROCESSLIST+barreira';}
            if(!$waiting)usleep(50000);}while(!$waiting&&microtime(true)<$deadline);
        echo 'Observação M3 '.$scenario.': '.$source."; conclusão após commit.\n";
        $check($waiting,'Espera InnoDB real '.$scenario);$check(!is_file($dir.'/result-A')&&!is_file($dir.'/result-B'),'Workers aguardam lock '.$scenario);$p->commit();
        $deadline=microtime(true)+25;while(!is_file($dir.'/result-A')||!is_file($dir.'/result-B')){clearstatcache();if(microtime(true)>$deadline)throw new RuntimeException('Workers sem resultado.');usleep(20000);}
        $a=json_decode(file_get_contents($dir.'/result-A'),true);$b=json_decode(file_get_contents($dir.'/result-B'),true);$statuses=[$a['status']??'erro',$b['status']??'erro'];
        $check(count(array_filter($statuses,static fn($v)=>$v==='sucesso'))===1&&count(array_filter($statuses,static fn($v)=>in_array($v,['409','422'],true)))===1,'Uma confirmação concorrente '.$scenario);
        $balance=$p->query('SELECT CAST(SUM(sinal*quantidade) AS DECIMAL(15,4)) FROM movimentacao WHERE insumo_id='.$item)->fetchColumn();
        $check($balance===($scenario==='retiradas'?'1.0000':($scenario==='devolucoes'?'4.0000':'5.0000')),'Saldo exato '.$scenario);
        if($scenario==='devolucoes'){
            $bad=$payload($ctx,'DEVOLUCAO','2');$caught=false;try{$s->register(1,'DEVOLUCAO',$bad,$key);}catch(InvalidArgumentException $e){$caught=true;}$check($caught,'Limite acumulado real após recarga');
        }
        if($scenario==='estornos')$check((int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE eh_estorno=1 AND movimentacao_referencia_id='.$origin)->fetchColumn()===1,'Uma só inversa real');
        foreach($children as $child)proc_close($child);$children=[];
    }
    // Falha depois de alterar situação original: rollback da inversa + original + auditorias.
    $item=$create('M3-ROLLBACK','5');$f=$s->form(1,'PERDA',$item,null,$key);$loss=$s->register(1,'PERDA',['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$item,'quantidade'=>'1','ocorrencia'=>$f['localNow'],'motivo_movimentacao_id'=>(string)$reason,'justificativa'=>'Falha controlada'],$key);
    $ctx=['item'=>$item,'origin'=>$loss];$v=$payload($ctx,'ESTORNO','');$before=(int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn();$audit=(int)$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();
    $p->exec("CREATE TRIGGER m3_falha BEFORE INSERT ON auditoria FOR EACH ROW BEGIN IF NEW.acao='MOVIMENTACAO_ESTORNADA' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintética M3'; END IF; END");
    $caught=false;try{$s->register(1,'ESTORNO',$v,$key);}catch(PDOException $e){$caught=true;}$check($caught,'Falha real na segunda auditoria');
    $check((int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$before&&(int)$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn()===$audit,'Rollback real de inversa e auditoria');
    $check($p->query('SELECT situacao FROM movimentacao WHERE id='.$loss)->fetchColumn()==='CONFIRMADA','Situação original restaurada por rollback');$p->exec('DROP TRIGGER m3_falha');
    $history=new \Cogran\Services\HistoricoMovimentacaoService($p,$policy);
    $check($history->search(1,['tipo'=>'PERDA'])['total']>=1,'Histórico no MariaDB nativo');
    $check($history->detail(1,$loss)['stock']['saldo']==='4.0000','Comprovante nativo após rollback');
    $p->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,3,1,0,?)')->execute(['Operador sintético','sandbox-operador',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),gmdate('Y-m-d H:i:s')]);$operator=(int)$p->lastInsertId();
    $own=$history->search($operator,['usuario_id'=>'1']);$check($own['total']===0&&!$own['money'],'PROPRIAS imposto em SQL nativo');
    $event=$p->query("SELECT valores_posteriores FROM auditoria WHERE acao='PERDA_REGISTRADA' AND entidade_id='".$loss."' ORDER BY id DESC LIMIT 1")->fetchColumn();$snapshot=json_decode($event,true);
    $check(isset($snapshot['tipo_movimentacao_id'],$snapshot['data_hora_registro'])&&!isset($snapshot['_versao']),'Snapshot canônico sem assinatura');
    echo "M3 InnoDB: $count verificações aprovadas; retiradas mistas, limite de devolução, duplo estorno, espera, rollback e consulta reais.\n";
}catch(Throwable $e){if(isset($options['worker'],$dir)&&is_dir($dir))file_put_contents($dir.'/result-'.$options['worker'],json_encode(['status'=>'erro','classe'=>get_class($e)]));fwrite(STDERR,'M3 InnoDB FALHA: '.get_class($e).': '.$e->getMessage()."\n");$failed=1;}
finally{if($p instanceof PDO&&$p->inTransaction())$p->rollBack();foreach($children as $child)if(is_resource($child)){if(proc_get_status($child)['running'])proc_terminate($child);proc_close($child);}}
exit($failed);
