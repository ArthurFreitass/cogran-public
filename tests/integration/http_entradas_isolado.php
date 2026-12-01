<?php
declare(strict_types=1);
// Somente servidor efêmero/SQLite; bloqueia rotas M1 antes de carregar o mapa real.
if(!in_array(PHP_SAPI,['cli','cli-server'],true)){http_response_code(404);exit;}
if(PHP_SAPI==='cli-server'){
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if($path==='/__health_m3'){echo 'm3-isolado';exit;}
    if(str_starts_with($path,'/cogran/public/assets/')){
        $root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.substr($path,22));
        if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){$types=['js'=>'text/javascript','css'=>'text/css','png'=>'image/png','svg'=>'image/svg+xml'];header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;}http_response_code(404);exit;
    }
    if(!in_array($path,['/cogran/public/movimentacoes','/cogran/public/movimentacoes/entrada','/cogran/public/movimentacoes/detalhes'],true)){http_response_code(404);exit;}
    require dirname(__DIR__).'/support/memoria_m3.php';\Cogran\Core\ErrorHandler::register();[$p,$password,$policy]=memoriaM3();
    $scenario=$_GET['cenario']??'';$fixtureAuth=new \Cogran\Services\AutenticacaoService($p,$policy);
    if($scenario==='operador'){
        $p->exec('INSERT INTO cargo_permissao VALUES(2,6,NULL)');$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute([password_hash($password,PASSWORD_DEFAULT)]);
        $token=$fixtureAuth->login('consulta-fixture',$password);
    }else $token=$fixtureAuth->login('admin-fixture',$password);
    $_SESSION=['auth_token'=>$token,'csrf'=>str_repeat('1',64)];
    $service=new \Cogran\Services\MovimentacaoService($p,$policy);
    if(in_array($scenario,['registrada','antigo'],true)){
        $f=$service->form(1,1,$_SESSION['csrf']);$service->entry(1,['_versao'=>$f['version'],'insumo_id'=>'1','quantidade'=>'1.50','ocorrencia'=>$f['localNow'],'documento'=>'NF-FIXTURE','confirmar'=>'1','fornecedor'=>'Fornecedor <sintético>'],$_SESSION['csrf']);
    }
    if($scenario==='negado')$p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=6');
    if($scenario==='inativo')$p->exec('UPDATE insumo SET ativo=0 WHERE id=1');
    if($scenario==='sem_sessao')$_SESSION=[];
    define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
    foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $property=>$value){$field=new ReflectionProperty(\Cogran\Controllers\M2Controller::class,$property);$field->setAccessible(true);foreach([$catalogs,$items,$operations,$movements] as $controller)$field->setValue($controller,$value);}
    $router->dispatch();exit;
}
$count=0;$process=null;$exit=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok)throw new RuntimeException($label);$count++;};
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('Porta indisponível.');$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);
    $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';$process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,__FILE__],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Servidor indisponível.');fclose($pipes[0]);
    $request=static function(string $path,?array $post=null)use($port):array{
        $h=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);$headers=[];
        curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>8,CURLOPT_HEADERFUNCTION=>static function($h,string $line)use(&$headers):int{$headers[]=trim($line);return strlen($line);}]);
        if($post!==null)curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$body=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_close($h);return [$status,(string)$body,implode("\n",$headers)];
    };
    $inspect=static function(string $html):DOMXPath{$old=libxml_use_internal_errors(true);$doc=new DOMDocument();$doc->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($doc);};
    $value=static fn(DOMXPath $x,string $expr):string=>(string)$x->evaluate('string('.$expr.')');
    $parse=static function(string $body)use($inspect,$value):array{$x=$inspect($body);$out=[];foreach(['_csrf','_versao','insumo_id','ocorrencia'] as $name)$out[$name]=$value($x,'//form[@method="post"]//input[@name="'.$name.'"]/@value');return $out+['quantidade'=>'2.50','documento'=>'NF-HTTP','confirmar'=>'1'];};
    for($n=0;$n<40;$n++){if($request('/movimentacoes')[0]===200)break;usleep(100000);}
    foreach(['/movimentacoes','/movimentacoes/entrada?insumo_id=1'] as $path){[$status,$body]=$request($path);$x=$inspect($body);$check($status===200&&$value($x,'//main//h1')==='Registrar entrada','GET da entrada');$check($value($x,'//aside//a[@aria-current="page"]/@href')==='/cogran/public/movimentacoes','Menu implementado ativo');}
    [, $body]=$request('/movimentacoes/entrada?insumo_id=1');$x=$inspect($body);$input=$parse($body);
    $check($x->query('//input[@id="saldo-entrada" and @readonly and not(@name)]')->length===1,'Saldo somente leitura e não enviado');
    $check($x->query('//label[@for="quantidade"]')->length===1&&$x->query('//input[@id="ocorrencia" and @type="datetime-local"]')->length===1,'Labels e ocorrência local');
    [$status,,$headers]=$request('/movimentacoes/entrada',$input);$check($status===303&&strpos($headers,'/movimentacoes/detalhes?id=2')!==false,'PRG identifica movimento criado');
    foreach([['_csrf'=>'invalido'],['_csrf'=>null]] as $bad)$check($request('/movimentacoes/entrada',array_replace($input,$bad))[0]===403,'CSRF obrigatório');
    $check($request('/movimentacoes/entrada?cenario=negado',$input)[0]===403,'RBAC POST');
    $check($request('/movimentacoes/entrada?cenario=negado')[0]===403,'RBAC GET');
    $check($request('/movimentacoes/entrada?cenario=sem_sessao')[0]===303,'Sessão obrigatória');
    [$status,$oldBody]=$request('/movimentacoes/entrada?cenario=antigo',$input+['fornecedor'=>'<antigo>']);
    $check($status===409,'Formulário antigo não gera segunda entrada');
    $oldChecks=[strpos($oldBody,'Dados digitados')!==false,strpos($oldBody,'NF-HTTP')!==false,strpos($oldBody,'&lt;antigo&gt;')!==false,$inspect($oldBody)->query('//main//form[@method="post"]')->length===0];
    $check(!in_array(false,$oldChecks,true),'Conflito preserva dados escapados sem permitir reenvio vencido');
    foreach([['quantidade'=>'0'],['quantidade'=>'1.001'],['documento'=>''],['ocorrencia'=>'2099-01-01T12:00'],['saldo'=>'999']] as $bad)$check($request('/movimentacoes/entrada',array_replace($input,$bad))[0]===422,'Validação de servidor');
    [$status,$badBody]=$request('/movimentacoes/entrada',array_replace($input,['quantidade'=>'errada','fornecedor'=>'<script>alert(1)</script>']));
    $check($status===422&&strpos($badBody,'value="errada"')!==false&&strpos($badBody,'&lt;script&gt;')!==false,'Erro preserva entrada escapada');
    [$status,$inactiveBody]=$request('/movimentacoes/entrada?cenario=inativo',$input);
    $check($status===422,'Inativo rejeitado no POST');
    $check(strpos($inactiveBody,'Dados digitados')!==false&&strpos($inactiveBody,'2.50')!==false&&strpos($inactiveBody,'NF-HTTP')!==false,'Rejeição de inativo preserva dados sem permitir lançamento');
    $check($request('/movimentacoes/entrada?insumo_id=999')[0]===404,'Insumo inexistente');
    $check($request('/movimentacoes/entrada?insumo_id=x')[0]===400,'ID manipulado');
    [$status,$body]=$request('/movimentacoes/detalhes?id=2&cenario=registrada');$x=$inspect($body);
    $check($status===200&&$value($x,'//main//h1')==='Entrada #2','Detalhe mínimo do lançamento');
    $check(strpos($body,'NF-FIXTURE')!==false&&strpos($body,'Fornecedor &lt;sintético&gt;')!==false,'Documento e fornecedor escapado');
    $check(strpos($body,'Brasília')!==false&&strpos($body,'Saldo posterior')!==false,'Datas, operador e snapshots consultáveis');
    [, $body]=$request('/movimentacoes/entrada?insumo_id=1&cenario=operador');$operator=$parse($body);$check(strpos($body,'name="custo_unitario"')===false,'Operador sem campo monetário');
    $check($request('/movimentacoes/entrada?cenario=operador',$operator)[0]===303,'Operador autorizado registra sem custo');
    $check($request('/movimentacoes/entrada?cenario=operador',$operator+['custo_unitario'=>'10'])[0]===403,'Adulteração monetária negada');
    $check($request('/movimentacoes/detalhes?id=1&cenario=operador')[0]===403,'Detalhe alheio negado ao operador');
    $check($request('/movimentacoes/detalhes?id=999')[0]===404,'Detalhe inexistente');
    $check($request('/movimentacoes/detalhes?id=x')[0]===400,'ID detalhe manipulado');
    $check($request('/movimentacoes/detalhes?id=1',[])[0]===405,'Sem POST de edição no detalhe');
    echo "RF016 HTTP isolado: $count verificações aprovadas; sem MariaDB.\n";
}catch(Throwable $e){fwrite(STDERR,'RF016 HTTP: FALHA '.$e->getMessage()."\n");$exit=1;}
finally{if(is_resource($process)){proc_terminate($process);proc_close($process);}}
exit($exit);
