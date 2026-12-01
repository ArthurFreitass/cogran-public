<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
ini_set('zend.exception_ignore_args','1'); ini_set('display_errors','0');
$options=getopt('', ['port:','datadir:','case:','work:']); $checks=0; $http=null;
$check=static function(bool $ok,string $why)use(&$checks):void{if(!$ok)throw new RuntimeException($why);$checks++;};
function installProcess(array $command,string $root,?array $input=null): array
{
    $proc=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($proc))throw new RuntimeException('Processo de ensaio indisponível.');
    if($input!==null)fwrite($pipes[0],json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    return [proc_close($proc),$out,$err];
}
function installHttp(string $base,string $path,string $jar,?array $post=null): array
{
    $ch=curl_init($base.$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_COOKIEJAR=>$jar,CURLOPT_COOKIEFILE=>$jar,CURLOPT_TIMEOUT=>10,CURLOPT_PROXY=>'']);
    if($post!==null){curl_setopt($ch,CURLOPT_POST,true);curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($post));}
    $raw=curl_exec($ch);if($raw===false)throw new RuntimeException('HTTP isolado indisponível.');
    $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$n=(int)curl_getinfo($ch,CURLINFO_HEADER_SIZE);curl_close($ch);
    return ['status'=>$status,'headers'=>substr($raw,0,$n),'body'=>substr($raw,$n)];
}
function installCsrf(array $response): string
{
    if(!preg_match('/name="_csrf" value="([^"]+)"/',$response['body'],$m))throw new RuntimeException('CSRF não encontrado.');
    return $m[1];
}
try{
    $work=realpath($options['work']??'');$root=realpath($options['case']??'');$data=realpath($options['datadir']??'');
    $temp=realpath(sys_get_temp_dir());$port=$options['port']??'';
    if(!$work||!$root||!$data||!$temp||strcasecmp(dirname($work),$temp)!==0
        ||!preg_match('/\Acogran-public-teste-[a-f0-9]{32}\z/',basename($work))
        ||!str_starts_with($root,$work.DIRECTORY_SEPARATOR)||!str_starts_with($data,$work.DIRECTORY_SEPARATOR)
        ||!ctype_digit($port)||(int)$port===3306)throw new RuntimeException('Ensaio fora de TEMP/porta descartável.');
    $p=new PDO('mysql:host=127.0.0.1;port='.$port.';charset=utf8mb4','root','',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $identity=$p->query('SELECT @@datadir d,@@port p,VERSION() v')->fetch();
    $check(strcasecmp(realpath($identity['d']),$data)===0&&(int)$identity['p']===(int)$port&&$identity['v']==='10.4.32-MariaDB','Instância isolada confirmada');
    require $root.'/scripts/lib/InstalacaoNova.php';
    $p->exec('CREATE DATABASE sentinela_publicacao');
    $p->exec('CREATE TABLE sentinela_publicacao.evidencia(id INT PRIMARY KEY)');
    $p->exec('INSERT INTO sentinela_publicacao.evidencia VALUES(7)');
    $input=['host'=>'127.0.0.1','port'=>$port,'name'=>'cogran_public_teste','username'=>'root','password'=>'','confirmar'=>'CRIAR BANCO NOVO'];
    [$code,$out]=installProcess([PHP_BINARY,$root.'/scripts/instalar_banco.php','--entrada-segura'],$root,$input);
    $result=json_decode($out,true);
    $check($code===0&&is_array($result)&&($result['reprovadas']??1)===0,'Instalador CLI concluiu: '.($code===0?'resposta inválida':'erro de instalação'));
    $checks+=$result['aprovadas'];
    $check($result['registros_estruturais']===121&&$result['dados_operacionais']===0,'Somente seeds estruturais, sem usuários/produção');
    $p->exec('USE cogran_public_teste');
    [$code]=installProcess([PHP_BINARY,$root.'/scripts/instalar_banco.php','--entrada-segura'],$root,$input);
    $check($code!==0,'Reinstalação recusada sem reaplicar DDL');
    $again=InstalacaoNova::verify($p);$check($again['estrutura']===$result['estrutura']&&$again['registros_estruturais']===121,'Estrutura preservada após recusa');
    $sentinel=$input;$sentinel['name']='sentinela_publicacao';$refused=false;
    try{InstalacaoNova::install($sentinel,$root);}catch(RuntimeException $e){$refused=str_contains($e->getMessage(),'já existe');}
    $check($refused&&(int)$p->query('SELECT id FROM sentinela_publicacao.evidencia')->fetchColumn()===7,'Banco preexistente não é sobrescrito');
    // Falha tardia de DDL exclusivamente na cópia de teste: não apagar/reexecutar.
    $last=$root.'/database/schema.sql';$original=file_get_contents($last);
    file_put_contents($last,$original."\nCREATE TABLE cargo (id INT PRIMARY KEY);\n");
    $partial=$input;$partial['name']='cogran_public_falha';$refused=false;
    try{InstalacaoNova::install($partial,$root);}catch(RuntimeException $e){$refused=str_contains($e->getMessage(),'DDL parcial');}
    finally{file_put_contents($last,$original);}
    $check($refused,'Falha SQL interrompe a instalação sem recuperação automática');
    $refused=false;try{InstalacaoNova::install($partial,$root);}catch(RuntimeException $e){$refused=str_contains($e->getMessage(),'já existe');}
    $check($refused,'Instalação parcial é recusada na segunda tentativa');
    // Configuração NOVA somente na cópia TEMP, nunca no candidato público.
    $db=['host'=>'127.0.0.1','port'=>$port,'name'=>'cogran_public_teste','username'=>'root','password'=>''];
    file_put_contents($root.'/config/database.php',"<?php\nreturn ".var_export($db,true).";\n");
    file_put_contents($root.'/config/app.php',"<?php\nreturn ['base_path'=>'','timezone'=>'UTC','debug'=>false];\n");
    $password=bin2hex(random_bytes(20));$admin=['nome'=>'Administrador sintético de instalação','login'=>'admin_instalacao','senha'=>$password,'confirmacao'=>$password,'banco_esperado'=>'cogran_public_teste'];
    require $root.'/tests/support/bootstrap-admin-casos.php';
    bootstrapAdminCases($p,$root,$options['case'],$work,$db,$admin,$check);
    [$code,$out,$err]=installProcess(['powershell.exe','-NoProfile','-ExecutionPolicy','Bypass','-File',
        $root.'/tests/support/bootstrap-admin-wrapper.ps1','-Wrapper',$options['case'].'/scripts/criar_admin.ps1','-PhpExecutable',PHP_BINARY],$work,$admin);
    $check($code===0&&str_contains($out,'Primeiro Administrador criado'),'Bootstrap real do primeiro Administrador');
    $check(!str_contains($out.$err,$password),'Wrapper não expõe a senha');
    $u=$p->query('SELECT u.senha_hash,u.cargo_id,c.nome FROM usuario u JOIN cargo c ON c.id=u.cargo_id')->fetch();
    $check($u['nome']==='Administrador'&&password_verify($password,$u['senha_hash'])&&$u['senha_hash']!==$password,'Cargo e hash do primeiro administrador');
    $check((int)$p->query('SELECT COUNT(*) FROM senha_historico')->fetchColumn()===1,'Histórico inicial gravado');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='PRIMEIRO_ADMINISTRADOR'")->fetchColumn()===1,'Uma auditoria inicial');
    $check((int)$p->query('SELECT COUNT(*) FROM cargo_permissao WHERE cargo_id='.(int)$u['cargo_id'])->fetchColumn()===27,'Permissões técnicas de Administrador');
    [$duplicateCode,$duplicateOut,$duplicateErr]=installProcess(['powershell.exe','-NoProfile','-ExecutionPolicy','Bypass','-File',
        $root.'/tests/support/bootstrap-admin-wrapper.ps1','-Wrapper',$options['case'].'/scripts/criar_admin.ps1','-PhpExecutable',PHP_BINARY],$work,$admin);
    $check($duplicateCode!==0&&str_contains($duplicateOut.$duplicateErr,'USUARIOS_EXISTENTES'),'Wrapper recusa segundo bootstrap');
    [$diagnosticCode]=installProcess([PHP_BINARY,$root.'/scripts/diagnosticar_banco.php'],$root);
    $check($diagnosticCode===0,'Diagnóstico reconhece tabelas do schema consolidado');
    $check((int)$p->query('SELECT COUNT(*) FROM usuario')->fetchColumn()===1&&(int)$p->query('SELECT troca_senha_obrigatoria FROM usuario')->fetchColumn()===1,'Conta única exige troca inicial');
    [$code]=installProcess([PHP_BINARY,$root.'/scripts/criar_admin.php','--entrada-segura'],$root,$admin);
    $check($code!==0&&(int)$p->query('SELECT COUNT(*) FROM usuario')->fetchColumn()===1,'Segundo bootstrap recusado');
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$httpPort=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);fclose($socket);
    $sessionDir=$work.'/sessions';mkdir($sessionDir);
    $http=proc_open([PHP_BINARY,'-d','session.save_path='.$sessionDir,'-S','127.0.0.1:'.$httpPort,'-t',$root.'/public'],
        [0=>['pipe','r'],1=>['file',$work.'/http.out','a'],2=>['file',$work.'/http.err','a']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($http))throw new RuntimeException('Servidor PHP isolado não iniciou.');fclose($pipes[0]);
    $base='http://127.0.0.1:'.$httpPort;$jar=$work.'/cookies';$ready=false;
    for($i=0;$i<80;$i++){usleep(100000);try{$r=installHttp($base,'/login',$jar);if($r['status']===200){$ready=true;break;}}catch(Throwable $e){}}
    $check($ready&&str_contains($r['body'],'lang="pt-BR"'),'Página inicial da cópia pública carrega');
    $check(installHttp($base,'/dashboard',$jar)['status']===303,'Dashboard requer autenticação');
    $check(installHttp($base,'/login',$jar,['login'=>$admin['login'],'senha'=>$password])['status']===403,'CSRF exigido no login');
    $r=installHttp($base,'/login',$jar);
    $r=installHttp($base,'/login',$jar,['_csrf'=>installCsrf($r),'login'=>$admin['login'],'senha'=>$password]);
    $check($r['status']===303,'Login real com credencial criada localmente');
    $r=installHttp($base,'/dashboard',$jar);
    $check($r['status']===303&&str_contains($r['headers'],'/alterar-senha'),'Troca obrigatória aplicada antes dos módulos');
    $r=installHttp($base,'/alterar-senha',$jar);$new=bin2hex(random_bytes(20));
    $r=installHttp($base,'/alterar-senha',$jar,['_csrf'=>installCsrf($r),'senha_atual'=>$password,'nova_senha'=>$new,'confirmacao'=>$new]);
    $check($r['status']===303&&str_contains($r['headers'],'/login'),'Troca inicial conclui e encerra a sessão');
    $r=installHttp($base,'/login',$jar);
    $r=installHttp($base,'/login',$jar,['_csrf'=>installCsrf($r),'login'=>$admin['login'],'senha'=>$new]);
    $check($r['status']===303&&(int)$p->query('SELECT troca_senha_obrigatoria FROM usuario')->fetchColumn()===0,'Login com senha definitiva');
    unset($password,$new,$admin);
    // Bootstrap/login/troca acima usam só DML. Guardas existentes de M4/M5
    // precisam visualizar triggers; conceder somente à conta desta fixture.
    $p->exec('GRANT TRIGGER ON `cogran_public_teste`.* TO \'bootstrap_leitura\'@\'127.0.0.1\'');
    foreach(['/usuarios','/cargos','/insumos','/movimentacoes/entrada','/movimentacoes/saida','/movimentacoes/perda',
        '/inventarios','/ajustes','/consumo','/consumo/producao/nova','/arquivos','/dashboard','/alertas','/cronograma',
        '/relatorios','/administracao','/auditoria'] as $path){
        $response=installHttp($base,$path,$jar);
        $check($response['status']===200,'Rota instalada: '.$path.' (HTTP '.$response['status'].')');
        $check(!str_contains($response['body'],'Fatal error')&&!str_contains($response['body'],'Warning:'),'Página sem erro PHP: '.$path);
    }
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/public/assets',FilesystemIterator::SKIP_DOTS)) as $asset){
        if(!$asset->isFile())continue;
        $path='/assets/'.str_replace('\\','/',substr($asset->getPathname(),strlen($root.'/public/assets')+1));
        $assetResponse=installHttp($base,$path,$jar);
        $check($assetResponse['status']===200&&strlen($assetResponse['body'])>0,'Asset público: '.$path);
        if($asset->getExtension()==='svg')$check(str_contains($assetResponse['headers'],'image/svg+xml'),'SVG neutro com MIME correto');
    }
    foreach(['/config/database.php','/scripts/criar_admin.php','/database/schema.sql','/storage/logs/privado.log'] as $path){
        $check(in_array(installHttp($base,$path,$jar)['status'],[403,404],true),'Arquivo interno não servido: '.$path);
    }
    foreach(['categoria','unidade_medida','insumo','lote_producao','movimentacao','inventario','consumo_efetivo','calculo_consumo','importacao','alerta','parametro_global'] as $table)
        $check((int)$p->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===0,'Nenhum dado operacional inventado: '.$table);
    $check((int)$p->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('cogran','cogran_demo')")->fetchColumn()===0,'Bancos originais ausentes da instância de teste');
    // Smoke visual opcional usando somente um Edge já instalado, sem downloads.
    $visual=[];$edge='C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
    if(is_file($edge)){
        [$code,$visualOut,$visualErr]=installProcess(['powershell.exe','-NoProfile','-ExecutionPolicy','Bypass','-File',
            $root.'/tests/support/capturar_login.ps1','-Url',$base.'/login','-OutputDirectory',$options['work']],$work);
        if($code!==0)fwrite(STDERR,substr(preg_replace('~(?:https?|wss?)://\S+~','[URL local omitida]',$visualErr),0,1800));
        $measures=json_decode($visualOut,true);
        $check($code===0&&is_array($measures)&&count($measures)===2,'Capturas com viewport real desktop/celular');
        foreach($measures as $m){
            $check($m['largura_documento']<=$m['viewport']&&$m['marca_carregada']===true,'Marca neutra e ausência de rolagem horizontal');
            $check(is_file($work.'/login-'.$m['tela'].'.png'),'Captura visual '.$m['tela']);
            $visual[]=$m['tela'];
        }
    }
    $report=['aprovadas'=>$checks,'reprovadas'=>0,'servidor'=>$identity['v'],'estrutura'=>$result['estrutura'],
        'registros_estruturais'=>121,'usuarios_antes_bootstrap'=>0,'dados_operacionais'=>0,
        'arquivos_sql'=>$result['arquivos_sql'],'diagnosticos_select'=>$result['diagnosticos_select'],
        'bootstrap_login_troca'=>'APROVADOS','rotas_m1_m9'=>'APROVADAS','assets'=>'APROVADOS','capturas'=>$visual,
        'bancos_originais'=>'SEM CONEXAO','falha_parcial'=>'PARADA SEM REAPLICACAO'];
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
}catch(Throwable $e){
    fwrite(STDERR,'Instalação isolada reprovada: '.($e instanceof PDOException?'falha SQL em '.basename($e->getFile()).':'.$e->getLine():$e->getMessage()).PHP_EOL);$failed=true;
}finally{if(is_resource($http)){if(proc_get_status($http)['running'])proc_terminate($http);proc_close($http);}}
exit(isset($failed)?1:0);
