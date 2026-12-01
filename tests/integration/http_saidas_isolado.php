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
    if(!in_array($path,['/cogran/public/movimentacoes/saida','/cogran/public/movimentacoes/saida/detalhes'],true)){http_response_code(404);exit;}
    require dirname(__DIR__).'/support/memoria_m3_saidas.php';\Cogran\Core\ErrorHandler::register();[$p,$password,$policy]=memoriaSaidas();
    $scenario=$_GET['cenario']??'';$fixtureAuth=new \Cogran\Services\AutenticacaoService($p,$policy);
    if($scenario==='operador'){
        $p->exec('INSERT INTO cargo_permissao VALUES(2,11,NULL)');$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute([password_hash($password,PASSWORD_DEFAULT)]);
        $token=$fixtureAuth->login('consulta-fixture',$password);
    }else $token=$fixtureAuth->login('admin-fixture',$password);
    $_SESSION=['auth_token'=>$token,'csrf'=>str_repeat('1',64)];
    $service=new \Cogran\Services\MovimentacaoService($p,$policy);
    if(in_array($scenario,['registrada','antigo','similar','zerada','critica'],true)){
        $f=$service->form(1,1,$_SESSION['csrf'],'SAIDA');$service->exit(1,['_versao'=>$f['version'],'insumo_id'=>'1','quantidade'=>$scenario==='zerada'?'12.5':($scenario==='critica'?'10':'1'),'motivo_movimentacao_id'=>'2','ocorrencia'=>$f['localNow'],'documento'=>'SAIDA-FIXTURE','confirmar'=>'1'],$_SESSION['csrf']);
    }
    if($scenario==='negado')$p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=11');
    if($scenario==='inativo')$p->exec('UPDATE insumo SET ativo=0 WHERE id=1');
    if($scenario==='sem_motivos')$p->exec('UPDATE motivo_movimentacao SET ativo=0 WHERE id=2');
    if($scenario==='motivo_alterado')$p->exec("UPDATE motivo_movimentacao SET nome='Alterado por outra pessoa' WHERE id=2");
    if($scenario==='sem_sessao')$_SESSION=[];
    define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
    foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $property=>$value){$field=new ReflectionProperty(\Cogran\Controllers\M2Controller::class,$property);$field->setAccessible(true);foreach([$catalogs,$items,$operations,$movements] as $controller)$field->setValue($controller,$value);}
    $router->dispatch();exit;
}
$count=0;$process=null;$exit=0;
$check=static function(bool $ok,string $label)use(&$count):void{if(!$ok)throw new RuntimeException($label);$count++;};
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,__FILE__],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Servidor indisponível');fclose($pipes[0]);
    $request=static function(string $path,?array $post=null)use($port):array{$h=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);$headers=[];curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>10,CURLOPT_HEADERFUNCTION=>static function($h,string $line)use(&$headers):int{$headers[]=trim($line);return strlen($line);}]);if($post!==null)curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$body=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_close($h);return [$status,(string)$body,implode("\n",$headers)];};
    $inspect=static function(string $html):DOMXPath{$old=libxml_use_internal_errors(true);$doc=new DOMDocument();$doc->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($doc);};
    $value=static fn(DOMXPath $x,string $expr):string=>(string)$x->evaluate('string('.$expr.')');
    $parse=static function(string $body)use($inspect,$value):array{$x=$inspect($body);$out=[];foreach(['_csrf','_versao','insumo_id','ocorrencia','_duplicidade','_expira_duplicidade'] as $name){$v=$value($x,'//form[@method="post"]//input[@name="'.$name.'"]/@value');if($v!=='')$out[$name]=$v;}return $out+['quantidade'=>'1','motivo_movimentacao_id'=>'2','documento'=>'SAIDA-HTTP','confirmar'=>'1'];};
    $base='/movimentacoes/saida';for($n=0;$n<40;$n++){if($request($base)[0]===200)break;usleep(100000);}
    [$status,$body]=$request($base.'?insumo_id=1');$x=$inspect($body);$input=$parse($body);
    $check($status===200&&$value($x,'//main//h1')==='Registrar saída','Formulário da entidade correta');$check($value($x,'//aside//a[@aria-current="page"]/@href')==='/cogran/public'.$base,'Menu correto');
    $check($value($x,'//main//form[@method="post"]/@action')==='/cogran/public'.$base,'Action correta');
    foreach(['saldo-saida','unidade-saida'] as $field)$check($x->query('//input[@id="'.$field.'" and @readonly and not(@name)]')->length===1,'Informação não manipulável '.$field);
    $check($x->query('//select[@name="motivo_movimentacao_id"]/option')->length===2&&strpos($body,'Perda fictícia')===false,'Somente motivos SAIDA ativos');
    [$status,,$headers]=$request($base,$input);$check($status===303&&strpos($headers,'/movimentacoes/saida/detalhes?id=2')!==false,'PRG para saída criada');
    foreach([['_csrf'=>null],['_csrf'=>'incorreto']] as $patch)$check($request($base,array_replace($input,$patch))[0]===403,'CSRF obrigatório');
    foreach(['GET','POST'] as $method)$check($request($base.'?cenario=negado',$method==='POST'?$input:null)[0]===403,'Permissão específica '.$method);
    $check($request($base.'?cenario=sem_sessao')[0]===303,'Sessão obrigatória');
    foreach([['quantidade'=>'0'],['quantidade'=>'-1'],['quantidade'=>'1.001'],['quantidade'=>'12.51'],['motivo_movimentacao_id'=>''],['motivo_movimentacao_id'=>'1'],['motivo_movimentacao_id'=>'3'],['motivo_movimentacao_id'=>'4'],['documento'=>''],['ocorrencia'=>'2099-01-01T12:00'],['saldo'=>'100'],['custo_unitario'=>'1']] as $patch)$check($request($base,array_replace($input,$patch))[0]===422,'Rejeição HTTP de campo');
    [$status,$bad]=$request($base,array_replace($input,['quantidade'=>'13']));$check($status===422&&strpos($bad,'12.5000 TST')!==false,'Insuficiência informa saldo');
    [$status,$bad]=$request($base,array_replace($input,['quantidade'=>'errada','documento'=>'<script>teste</script>']));$check($status===422&&strpos($bad,'value="errada"')!==false&&strpos($bad,'&lt;script&gt;')!==false,'Campos preservados e escapados');
    [$status,$old]=$request($base.'?cenario=antigo',$input);$check($status===409&&strpos($old,'Dados digitados')!==false&&$inspect($old)->query('//main//form[@method="post"]')->length===0,'Aba antiga não permite reenvio');
    $check($request($base.'?cenario=motivo_alterado',$input)[0]===409,'Catálogo alterado invalida confirmação');
    [$status,$empty]=$request($base.'?insumo_id=1&cenario=sem_motivos');$check($status===200&&strpos($empty,'Não há motivos ativos de SAÍDA')!==false&&$inspect($empty)->query('//main//button[@type="submit" and @disabled]')->length===1,'Catálogo vazio explícito');$check($request($base.'?cenario=sem_motivos',$input)[0]===422,'Catálogo vazio bloqueia POST direto');
    [$status,$body]=$request($base.'?cenario=inativo',$input);$check($status===422&&strpos($body,'Dados digitados')!==false,'Inativo rejeitado e dados preservados');
    $check($request($base.'?insumo_id=999')[0]===404&&$request($base.'?insumo_id=x')[0]===400,'IDs de insumo');
    [, $body]=$request($base.'?insumo_id=1&cenario=similar');$similar=$parse($body);[$status,$warn]=$request($base.'?cenario=similar',$similar);$wx=$inspect($warn);
    $check($status===422&&strpos($warn,'Possível saída duplicada')!==false&&$wx->query('//textarea[@name="justificativa_duplicidade" and @required]')->length===1,'Aviso exige confirmação e justificativa no servidor');
    $confirmed=array_replace($similar,$parse($warn),['confirmar_semelhante'=>'1','justificativa_duplicidade'=>'Nova operação sintética intencional']);
    [$status,,$headers]=$request($base.'?cenario=similar',$confirmed);$check($status===303&&strpos($headers,'/saida/detalhes?id=3')!==false,'Confirmação intencional vinculada aceita');
    foreach([['documento'=>'MUDOU'],['quantidade'=>'0.99'],['_duplicidade'=>'forjada']] as $patch)$check($request($base.'?cenario=similar',array_replace($confirmed,$patch))[0]===409,'Proposta adulterada não grava');
    $check($request($base.'?cenario=similar',array_replace($confirmed,['justificativa_duplicidade'=>'']))[0]===422,'Justificativa obrigatória');
    [$status,$body]=$request($base.'/detalhes?id=2&cenario=registrada');$x=$inspect($body);$check($status===200&&$value($x,'//main//h1')==='Saída #2','Detalhe compartilhado correto');
    foreach(['Retirada fictícia de homologação','SAIDA-FIXTURE','Saldo anterior','Saldo posterior','Brasília'] as $text)$check(strpos($body,$text)!==false,'Rastreabilidade no detalhe '.$text);
    $check($request($base.'/detalhes?id=1')[0]===404,'Detalhe não confunde ENTRADA');$check($request($base.'/detalhes?id=2',[])[0]===405,'Sem edição via POST');
    [, $body]=$request($base.'?insumo_id=1&cenario=operador');$operator=$parse($body);$check($request($base.'?cenario=operador',$operator)[0]===303,'Operador autorizado somente para saída');$check($request($base.'/detalhes?id=1&cenario=operador')[0]===404,'Operador não usa saída para ler entrada');
    foreach(['/login','/usuarios','/movimentacoes/entrada'] as $path)$check($request($path)[0]===404,'Fixture não despacha outros módulos');
    echo "RF017 HTTP isolado: $count verificações aprovadas; sem MariaDB.\n";
}catch(Throwable $e){fwrite(STDERR,'RF017 HTTP: FALHA '.$e->getMessage()."\n");$exit=1;}
finally{if(is_resource($process)){proc_terminate($process);proc_close($process);}}
exit($exit);
