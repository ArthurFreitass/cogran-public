<?php
declare(strict_types=1);
if(!in_array(PHP_SAPI,['cli','cli-server'],true))exit;
if(PHP_SAPI==='cli-server'){
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if($path==='/__health_m3_integrado'){echo 'm3-integrado';exit;}
    if(str_starts_with($path,'/cogran/public/assets/')){
        $root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.substr($path,22));
        if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){header('Content-Type: '.(pathinfo($file,PATHINFO_EXTENSION)==='css'?'text/css':'text/javascript'));readfile($file);exit;}http_response_code(404);exit;
    }
    if(!preg_match('~^/cogran/public/movimentacoes/(perda|devolucao|consumo|estorno|historico)(/detalhes)?$~',$path)){http_response_code(404);exit;}
    require dirname(__DIR__).'/support/memoria_m3_integrado.php';
    \Cogran\Core\ErrorHandler::register();[$p,$password,$policy]=memoriaM3Integrado();$fixtureAuth=new \Cogran\Services\AutenticacaoService($p,$policy);
    $token=$fixtureAuth->login('admin-fixture',$password);$_SESSION=['auth_token'=>$token,'csrf'=>str_repeat('1',64)];
    $s=new \Cogran\Services\MovimentacaoService($p,$policy,null,static fn():string=>gmdate('Y-m-d').' 12:00:00');$f=$s->form(1,1,$_SESSION['csrf'],'SAIDA');
    $s->exit(1,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','quantidade'=>'4','motivo_movimentacao_id'=>'2','documento'=>'ORIGEM-HTTP','ocorrencia'=>$f['localNow']],$_SESSION['csrf']);
    $scenario=$_GET['cenario']??'';
    if($scenario==='negado')$p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id IN(10,12,13,14,15,16)');
    if($scenario==='sem_causa')$p->exec('UPDATE motivo_movimentacao SET ativo=0 WHERE id=3');
    if($scenario==='sem_sessao')$_SESSION=[];
    if($scenario==='operador'){$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute([password_hash($password,PASSWORD_DEFAULT)]);$_SESSION['auth_token']=$fixtureAuth->login('consulta-fixture',$password);}
    define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
    foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $name=>$value){$property=new ReflectionProperty(\Cogran\Controllers\M2Controller::class,$name);$property->setAccessible(true);$property->setValue($complement,$value);if(isset($history))$property->setValue($history,$value);}
    $router->dispatch();exit;
}
$count=0;$process=null;$failed=0;
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,__FILE__],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);fclose($pipes[0]);
    $request=static function(string $path,?array $data=null)use($port):array{$c=curl_init('http://127.0.0.1:'.$port.'/cogran/public/movimentacoes/'.$path);$headers=[];curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>8,CURLOPT_HEADERFUNCTION=>static function($c,$line)use(&$headers){$headers[]=trim($line);return strlen($line);}]);if($data!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);$body=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,(string)$body,implode("\n",$headers)];};
    $check=static function($ok,string $label)use(&$count){if(!$ok)throw new RuntimeException($label);$count++;};
    $parse=static function(string $html):array{$d=new DOMDocument();$old=libxml_use_internal_errors(true);$d->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);$x=new DOMXPath($d);$out=[];foreach($x->query('//main//form[@method="post"]//input[@name]') as $el)if(!in_array($el->getAttribute('name'),['quantidade','documento'],true))$out[$el->getAttribute('name')]=$el->getAttribute('value');$out['confirmar']='1';return $out;};
    for($n=0;$n<40;$n++){if($request('perda')[0]===200)break;usleep(100000);}
    $modes=['018'=>['perda','insumo_id=1'],'019'=>['devolucao','origem_id=2'],'020'=>['consumo','insumo_id=1'],'021'=>['estorno','origem_id=2']];
    $option=getopt('',['rf:']);$selected=$option['rf']??'018';
    foreach($modes as $rf=>[$path,$query]){
        if($selected!=='all'&&$selected!==(string)$rf)continue;
        [$status,$body]=$request($path.'?'.$query);$check($status===200&&strpos($body,'name="_versao"')!==false,'GET '.$path);$data=$parse($body)+['quantidade'=>'1','justificativa'=>'Fictícia <segura>'];
        if($rf==='018')$data['motivo_movimentacao_id']='3';
        if($rf==='021')unset($data['quantidade']);
        [$status,,$headers]=$request($path,$data);$check($status===303&&strpos($headers,'/historico/detalhes?id=')!==false,'PRG '.$path);
        $check($request($path.'?cenario=negado',$data)[0]===403,'RBAC '.$path);
        $check($request($path.'?cenario=sem_sessao')[0]===303,'Sessão '.$path);
        $check($request($path,array_replace($data,['_csrf'=>'invalido']))[0]===403,'CSRF '.$path);
        [$status,$bad]=$request($path,array_replace($data,['justificativa'=>'','documento'=>'<script>']));
        $check($status===422&&strpos($bad,'&lt;script&gt;')!==false,'Erro e escape '.$path);
        if($rf==='018')$check($request($path.'?cenario=sem_causa',$data)[0]===422,'Catálogo ausente');
    }
    if(in_array($selected,['all','022'],true)){
        [$status,$body]=$request('historico');$check($status===200&&strpos($body,'Histórico de movimentações')!==false,'Histórico HTTP');
        [$status,$body]=$request('historico/detalhes?id=2');$check($status===200&&strpos($body,'ORIGEM-HTTP')!==false,'Comprovante HTTP consultável');
        $check($request('historico?cenario=negado')[0]===403,'Histórico RBAC');
        $check($request('historico/detalhes?id=2&cenario=operador')[0]===404,'Escopo próprio no detalhe');
        [$status,$body]=$request('historico?cenario=operador&usuario_id=1');$check($status===200&&strpos($body,'Nenhuma movimentação encontrada')!==false&&strpos($body,'<th>Custo informativo</th>')===false,'Escopo próprio e omissão financeira');
        $check($request('historico?tipo=ERRO')[0]===422,'Filtro rejeitado');
        $check($request('historico',[])[0]===405,'Histórico não aceita POST');
    }
    if(in_array($selected,['all','021'],true)){
        [$status,$missing]=$request('estorno?origem_id=99999999');
        $check($status===404,'Origem inexistente retorna404');
        $check(strpos($missing,'Movimentação ou insumo não encontrado')!==false,'Mensagem pública sem detalhes internos');
        $check(strpos($missing,'/assets/css/app.css?v=')!==false&&strpos($missing,'id="sidebar"')!==false,'404 usa assets e layout compartilhado');
        $check(strpos($missing,'href="/cogran/public/movimentacoes/estorno"')!==false,'Retorno estático sem repetir ID inexistente');
        $check(strpos($missing,'Stack trace')===false&&strpos($missing,'SQLSTATE')===false,'404 não expõe exceção');
    }
    echo "HTTP M3 RF$selected: $count verificações aprovadas, SQLite/porta efêmera.\n";
}catch(Throwable $e){fwrite(STDERR,'HTTP M3 FALHA: '.$e->getMessage()."\n");$failed=1;}
finally{if(is_resource($process)){proc_terminate($process);proc_close($process);}}
exit($failed);
