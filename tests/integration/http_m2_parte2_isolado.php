<?php
declare(strict_types=1);
// Mapa de rotas real; todas as dependências M2 injetadas com SQLite em memória.
if(!in_array(PHP_SAPI,['cli','cli-server'],true)){http_response_code(404);exit;}
if(PHP_SAPI==='cli-server'){
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if($path==='/__health'){echo 'm2-parte2-isolado';exit;}
    if(str_starts_with($path,'/cogran/public/assets/')){
        $root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.substr($path,22));
        if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){$types=['js'=>'text/javascript','css'=>'text/css','png'=>'image/png','svg'=>'image/svg+xml'];header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;}http_response_code(404);exit;
    }
    $allowed=['/categorias','/categorias/novo','/categorias/editar','/unidades-medida','/unidades-medida/novo','/unidades-medida/editar','/insumos','/insumos/novo','/insumos/consulta','/insumos/detalhes','/insumos/editar','/insumos/situacao','/insumos/parametros'];
    if(!in_array(substr($path,strlen('/cogran/public')),$allowed,true)||!str_starts_with($path,'/cogran/public/')){http_response_code(404);exit;}
    require dirname(__DIR__).'/support/memoria_m2_parte2.php';\Cogran\Core\ErrorHandler::register();[$p,$password,$policy]=memoriaM2Parte2();
    $p->exec("INSERT INTO insumo VALUES(2,'ZERO-2','Item zerado',NULL,1,1,1,NULL,'2026-01-01')");
    $auth=new \Cogran\Services\AutenticacaoService($p,$policy);$_SESSION=['auth_token'=>$auth->login('admin-fixture',$password),'csrf'=>str_repeat('1',64)];
    $scenario=$_GET['cenario']??'';
    if($scenario==='negado')$p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id IN(5,7,9)');
    if($scenario==='sem_valores')$p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=8');
    if($scenario==='conflito')$p->exec("UPDATE insumo SET nome='Edição de outra aba' WHERE id=1");
    if($scenario==='inativo')$p->exec("UPDATE insumo SET ativo=0,motivo_desativacao='Somente teste' WHERE id=2");
    // Cinco níveis renderizados pelas Views reais, só na fixture SQLite.
    if($scenario==='rf015_visual'){
        $past=gmdate('Y-m-d H:i:s',time()-30*86400);
        $p->exec("UPDATE insumo SET ativo=0,motivo_desativacao='Somente fixture visual' WHERE id=2");
        foreach([3=>'Normal',4=>'Reposição',5=>'Crítico'] as $id=>$name){
            $p->prepare("INSERT INTO insumo VALUES(?,?,?,NULL,1,1,1,NULL,?)")->execute([$id,'VISUAL-'.$id,'Material '.$name,$past]);
            $p->prepare("INSERT INTO insumo_parametro_reposicao VALUES(?,?,'5.0000',3,7,5,?,NULL,1)")->execute([$id,$id,substr($past,0,10)]);
            $quantity=[3=>'35.0000',4=>'30.0000',5=>'15.0000'][$id];
            $balance=[3=>'25.0000',4=>'20.0000',5=>'5.0000'][$id];
            foreach([[1,$quantity,1,$past,'0.0000',$quantity],[2,'10.0000',-1,gmdate('Y-m-d H:i:s'),$quantity,$balance]] as [$type,$amount,$sign,$when,$before,$after]){
                $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior) VALUES(?,?,?,?,?,?,1,'MANUAL',0,'CONFIRMADA',?,?)")->execute([$id,$type,$amount,$sign,$when,$when,$before,$after]);
            }
        }
    }
    if($scenario==='sem_sessao')$_SESSION=[];
    if($scenario==='paginado')for($n=3;$n<=27;$n++)$p->prepare("INSERT INTO insumo VALUES(?,?,?,NULL,1,1,1,NULL,'2026-01-01')")->execute([$n,'PAG-'.$n,'Material página '.$n]);
    $fixtureAuth=$auth;define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
    foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $property=>$value){$field=new ReflectionProperty(\Cogran\Controllers\M2Controller::class,$property);$field->setAccessible(true);foreach([$catalogs,$items,$operations] as $controller)$field->setValue($controller,$value);}
    $router->dispatch();exit;
}
$checks=0;$process=null;$exit=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('Porta indisponível');$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,__FILE__],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Servidor indisponível');fclose($pipes[0]);
    $request=static function(string $url,?array $post=null)use($port):array{$h=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$url);$headers=[];curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>8,CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$headers):int{$headers[]=trim($line);return strlen($line);}]);if($post!==null)curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$body=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_close($h);return [$status,is_string($body)?$body:'',implode("\n",$headers)];};
    for($i=0;$i<40;$i++){if($request('/insumos/consulta')[0]===200)break;usleep(100000);}
    $parse=static function(string $html):array{preg_match('/name="_csrf" value="([a-f0-9]+)"/',$html,$c);preg_match('/name="_versao" value="([a-f0-9]+)"/',$html,$v);return ['_csrf'=>$c[1]??'','_versao'=>$v[1]??'','confirmar'=>'1'];};
    $inspect=static function(string $html):DOMXPath{$before=libxml_use_internal_errors(true);$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($before);return new DOMXPath($dom);};
    $value=static fn(DOMXPath $x,string $query):string=>(string)$x->evaluate('string('.$query.')');
    foreach(['/insumos/consulta'=>'Consultar insumos','/insumos/detalhes?id=1'=>'Material fictício','/insumos/editar?id=1'=>'Editar insumo','/insumos/parametros?id=1'=>'Configurar reposição','/insumos/situacao?id=1'=>'Desativar insumo','/insumos/situacao?id=2&cenario=inativo'=>'Reativar insumo'] as $url=>$heading){[$status,$body]=$request($url);$x=$inspect($body);$check($status===200&&$value($x,'//main//h1')===$heading,'Conteúdo real da rota '.$url);$check($value($x,'//aside//a[@aria-current="page"]/@href')==='/cogran/public/insumos/consulta','Sidebar de consulta correta');$check($x->query('//main//*[@role="status"]')->length>=($heading==='Consultar insumos'||$heading==='Material fictício'?1:0),'Sinalização acessível');}
    [, $body]=$request('/insumos/consulta');$x=$inspect($body);$check($value($x,'//main//form[@method="get"]/@action')==='/cogran/public/insumos/consulta','Pesquisa na rota correta');
    $href=$value($x,'//main//table//a[1]/@href');$check($href==='/cogran/public/insumos/detalhes?id=2','Link de detalhe corresponde à linha ordenada');[$status,$detail]=$request(substr($href,strlen('/cogran/public')));$check($status===200&&$value($inspect($detail),'//main//h1')==='Item zerado','Seguir link de detalhe');
    foreach(['codigo','nome','categoria_id','ativo','nivel','ordenar','direcao'] as $name)$check($x->query('//main//form//*[@name="'.$name.'"]')->length===1,'Filtro presente '.$name);
    [, $body]=$request('/insumos/consulta?nome=naoexiste');$check(strpos($body,'Nenhum insumo encontrado')!==false,'Estado vazio');
    [, $body]=$request('/insumos/consulta?cenario=paginado&nome=Material&ordenar=codigo&direcao=DESC');$x=$inspect($body);$href=$value($x,'//main//nav[@aria-label="Paginação"]//a/@href');$check(strpos($href,'pagina=2')!==false&&strpos($href,'nome=Material')!==false&&strpos($href,'ordenar=codigo')!==false&&strpos($href,'direcao=DESC')!==false,'Paginação conserva filtros');
    foreach(['/insumos/consulta','/insumos/detalhes?id=1','/insumos/editar?id=1'] as $url){[$status,$body]=$request($url.(strpos($url,'?')===false?'?':'&').'cenario=sem_valores');$check($status===200,'Consulta não monetária');foreach(['Custo vigente','Custo unitário','Valor do estoque','name="custo_unitario"','Histórico de custos','10.0000'] as $secret)$check(strpos($body,$secret)===false,'HTML sem informação financeira '.$secret);}
    [, $body]=$request('/insumos/editar?id=1');$x=$inspect($body);$check($x->query('//input[@name="codigo" and @readonly]')->length===1,'Código bloqueado RN030');$check($x->query('//main//form//*[@name="unidade_medida_id"]')->length===0,'Unidade bloqueada RN031');
    foreach(['/insumos/editar?id=1'=>['nome'=>'Nome HTTP'], '/insumos/parametros?id=1'=>['dias_seguranca'=>'16','vigencia_parametros'=>gmdate('Y-m-d')], '/insumos/situacao?id=2'=>['acao'=>'desativar','motivo'=>'Motivo isolado']] as $url=>$fields){
        [, $body]=$request($url);$x=$inspect($body);$action=$value($x,'//main//form[@data-loading-form]/@action');$check($action==='/cogran/public'.$url,'POST na rota do requisito');$v=$parse($body)+$fields;[$status,,$headers]=$request($url,$v);$check($status===303&&strpos($headers,'Location: /cogran/public/insumos/consulta')!==false,'POST válido PRG');
        $check($request($url,array_replace($v,['_csrf'=>'invalido']))[0]===403,'CSRF requisito');$check($request($url.'&cenario=negado',$v)[0]===403,'RBAC POST');$check($request($url.'&cenario=negado')[0]===403,'RBAC GET');$check($request($url,array_replace($v,['_versao'=>'antiga']))[0]===409,'Versão antiga 409');
        [$status,$invalid]=$request($url,array_replace($v,['confirmar'=>'0']));$check($status===422&&strpos($invalid,'role="alert"')!==false&&$value($inspect($invalid),'//main//form[@data-loading-form]/@action')===$action,'422 mantém entidade/formulário');
    }
    [, $body]=$request('/insumos/editar?id=1');$v=$parse($body)+['nome'=>'Nome HTTP'];$check($request('/insumos/editar?id=1&cenario=conflito',$v)[0]===409,'Concorrência por edição real de fixture');
    [, $body]=$request('/insumos/situacao?id=1');[$status,$body]=$request('/insumos/situacao?id=1',$parse($body)+['acao'=>'desativar','motivo'=>'Tentativa']);$check($status===422&&strpos($body,'saldo deve ser zero')!==false,'Desativação com saldo bloqueada HTTP');
    [, $body]=$request('/insumos/situacao?id=2&cenario=inativo');$check($request('/insumos/situacao?id=2&cenario=inativo',$parse($body)+['acao'=>'ativar'])[0]===303,'Reativação HTTP');
    foreach(['/insumos/consulta','/insumos/detalhes?id=1'] as $url)$check($request($url.(strpos($url,'?')===false?'?':'&').'cenario=negado')[0]===403,'RBAC consulta');
    $check($request('/insumos/detalhes?id=0')[0]===400&&$request('/insumos/detalhes?id=999')[0]===404,'ID inválido/inexistente');$check($request('/insumos/consulta',[])[0]===405,'Consulta sem POST');$check($request('/insumos/consulta?ordenar=nome%3BDROP')[0]===422,'Ordenação adulterada');$check($request('/insumos/consulta?cenario=sem_sessao')[0]===303,'Sessão necessária');
    foreach(['/categorias'=>['/categorias/novo','Cadastrar categoria'], '/unidades-medida'=>['/unidades-medida/novo','Cadastrar unidade de medida']] as $url=>[$destination,$heading]){[, $body]=$request($url);$href=$value($inspect($body),'//main//div[contains(@class,"page-heading")]/a/@href');$check($href==='/cogran/public'.$destination,'Criar mantém entidade antiga');[, $body]=$request($destination);$check($value($inspect($body),'//main//h1')===$heading,'Regressão formulário catálogo');}
    foreach(['/assets/css/app.css','/assets/js/modules/cadastro-insumos.js','/assets/img/project-mark.svg'] as $asset)$check($request($asset)[0]===200,'Asset disponível');
    foreach(['/login','/dashboard','/usuarios'] as $url)$check($request($url)[0]===404,'Fixture impede MariaDB fora do M2');
    echo "M2 parte 2 HTTP isolado: $checks verificações aprovadas; sem MariaDB.\n";
}catch(Throwable $e){fwrite(STDERR,'M2 parte 2 HTTP: FALHA '.get_class($e).': '.$e->getMessage()."\n");$exit=1;}
finally{if(is_resource($process)){proc_terminate($process);proc_close($process);}}
exit($exit);
