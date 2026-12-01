<?php
declare(strict_types=1);
// HTTP real apenas em servidor efêmero com SQLite em memória; nunca MariaDB.
if(!in_array(PHP_SAPI,['cli','cli-server'],true)){http_response_code(404);exit;}
if(PHP_SAPI==='cli-server'){
    $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if($path==='/__health'){echo 'm2-isolado';exit;}
    if(str_starts_with($path,'/cogran/public/assets/')){
        $asset=substr($path,22);$root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.$asset);
        if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){
            $types=['js'=>'text/javascript','css'=>'text/css','png'=>'image/png','svg'=>'image/svg+xml'];header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;
        }http_response_code(404);exit;
    }
    // Mesmo carregando o mapa real, nunca despachar M1 ou outras rotas com PDO padrão.
    if(!in_array($path,['/cogran/public/categorias','/cogran/public/categorias/novo','/cogran/public/categorias/editar','/cogran/public/categorias/inativar','/cogran/public/unidades-medida','/cogran/public/unidades-medida/novo','/cogran/public/unidades-medida/editar','/cogran/public/insumos','/cogran/public/insumos/novo'],true)){http_response_code(404);exit;}
    require dirname(__DIR__).'/support/memoria_m2.php';\Cogran\Core\ErrorHandler::register();
    [$p,$password,$policy]=memoriaM2();
    $p->exec("INSERT INTO categoria(nome,descricao,ativo) VALUES('Categoria ficticia','Teste isolado',1);INSERT INTO unidade_medida(sigla,nome,casas_decimais,ativo) VALUES('kg','Unidade ficticia',2,1)");
    $auth=new \Cogran\Services\AutenticacaoService($p,$policy);$_SESSION=['auth_token'=>$auth->login('admin-fixture',$password),'csrf'=>str_repeat('1',64)];
    if(($_GET['cenario']??'')==='negado')$p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id IN(4,5)');
    if(($_GET['cenario']??'')==='conflito')$p->exec("UPDATE categoria SET nome='Dados de outra aba' WHERE id=1");
    if(($_GET['cenario']??'')==='vazio')$p->exec(str_starts_with($path,'/cogran/public/unidades-medida')?'DELETE FROM unidade_medida':'DELETE FROM categoria');
    if(($_GET['cenario']??'')==='paginado'){
        for($n=1;$n<=21;$n++){
            $p->prepare('INSERT INTO categoria(nome,ativo) VALUES(?,1)')->execute(['Categoria de pagina '.$n]);
            $p->prepare('INSERT INTO unidade_medida(sigla,nome,casas_decimais,ativo) VALUES(?,?,0,1)')->execute(['u'.$n,'Unidade de pagina '.$n]);
            $p->prepare('INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES(?,?,1,1,1,?)')->execute(['PAG-'.$n,'Item de pagina '.$n,'2033-01-01 00:00:00']);
        }
    }
    // Usa o mapa real. Injeta somente nas instâncias M2 antes de despachar;
    // suas conexões/auth ficam exclusivamente no SQLite, nunca no MariaDB.
    $fixtureAuth=$auth;define('COGRAN_ROOT',dirname(__DIR__,2));
    $config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);
    require COGRAN_ROOT.'/routes/web.php';
    foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $property=>$value){
        $field=new ReflectionProperty(\Cogran\Controllers\M2Controller::class,$property);$field->setAccessible(true);
        foreach([$catalogs,$items] as $controller)$field->setValue($controller,$value);
    }
    $router->dispatch();exit;
}
$checks=0;$process=null;$pipes=[];$exit=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$socket)throw new RuntimeException('Porta indisponível');$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,__FILE__],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Servidor indisponível');fclose($pipes[0]);
    $request=static function(string $url,?array $post=null)use($port):array{$h=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$url);$headers=[];curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>1,CURLOPT_TIMEOUT=>8,CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$headers):int{$headers[]=trim($line);return strlen($line);}]);if($post!==null)curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$body=curl_exec($h);$status=(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_close($h);return [$status,is_string($body)?$body:'',implode("\n",$headers)];};
    for($i=0;$i<40;$i++){if($request('/categorias')[0]===200)break;usleep(100000);}
    foreach(['/categorias','/categorias/novo','/categorias/editar?id=1','/categorias/inativar?id=1','/unidades-medida','/unidades-medida/novo','/unidades-medida/editar?id=1','/insumos','/insumos/novo'] as $url){[$status,$body]=$request($url);$check($status===200&&strpos($body,'<h1>')!==false,'GET integrado '.$url);}
    $parse=static function(string $html):array{preg_match('/name="_csrf" value="([a-f0-9]+)"/',$html,$c);preg_match('/name="_versao" value="([a-f0-9]+)"/',$html,$v);return ['_csrf'=>$c[1]??'','_versao'=>$v[1]??'','confirmar'=>'1'];};
    $inspect=static function(string $html):DOMXPath{
        $before=libxml_use_internal_errors(true);$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($before);return new DOMXPath($dom);
    };
    $value=static function(DOMXPath $x,string $query):string{return (string)$x->evaluate('string('.$query.')');};
    foreach(['/categorias'=>['categoria','Categorias','descricao','Cadastrar categoria'], '/unidades-medida'=>['unidade_medida','Unidades de medida','sigla','Cadastrar unidade de medida']] as $route=>[$entity,$title,$field,$heading]){
        foreach(['','?cenario=vazio'] as $scenario){
            [, $body]=$request($route.$scenario);$x=$inspect($body);
            $href=$value($x,'//main//div[contains(@class,"page-heading")]/a/@href');
            $check($href==='/cogran/public'.$route.'/novo','Criar aponta à entidade correta: '.$route.$scenario);
            [, $formBody]=$request(substr($href,strlen('/cogran/public')));$fx=$inspect($formBody);
            $check($value($fx,'//main//h1')===$heading,'Seguir botão abre formulário correto: '.$route);
        }
        [, $body]=$request($route);$x=$inspect($body);
        $check($value($x,'//main//form[@method="get"]/@action')==='/cogran/public'.$route,'Pesquisa mantém catálogo correto');
        $check($value($x,'//main//table//a[1]/@href')==='/cogran/public'.$route.'/editar?id=1','Link de edição da entidade');
        foreach(['/novo'=>['Cadastrar',null],'/editar?id=1'=>['Editar',1]] as $suffix=>[$verb,$id]){
            [$status,$body]=$request($route.$suffix);$x=$inspect($body);
            $expectedHeading=$verb.' '.($entity==='categoria'?'categoria':'unidade de medida');
            $check($status===200&&$value($x,'//main//h1')===$expectedHeading,'Título de criação/edição');
            $check($value($x,'//title')===$title.' · COGRAN','Título da página');
            $check($value($x,'//main//p[contains(@class,"breadcrumb")]/a')===$title&&$value($x,'//main//p[contains(@class,"breadcrumb")]/a/@href')==='/cogran/public'.$route,'Breadcrumb da entidade');
            $check($value($x,'//main//form[@data-loading-form]/@action')==='/cogran/public'.$route.$suffix,'POST mantém rota correta');
            $check($value($x,'//main//form[@data-loading-form]//button[@type="submit"]')===$verb,'Botão corresponde à operação');
            $check($x->query('//main//form//*[@name="'.$field.'"]')->length===1,'Campo específico da entidade');
            $check($x->query('//main//form//*[@name="'.($entity==='categoria'?'sigla':'descricao').'"]')->length===0,'Sem campo da outra entidade');
            $check($x->query('//main//form//*[@name="casas_decimais"]')->length===($entity==='categoria'?0:1),'Precisão somente nas unidades');
            $check($x->query('//main//form//*[@name="_csrf"]')->length===1&&$x->query('//main//form//*[@name="_versao"]')->length===1,'Proteções presentes no formulário');
            $check($value($x,'//aside//a[@aria-current="page"]/@href')==='/cogran/public'.$route,'Menu M2 ativo correto');
            $input=$parse($body)+($entity==='categoria'?['nome'=>'Categoria via formulário','descricao'=>'Conteúdo correto']:['nome'=>'Unidade via formulário','sigla'=>$id?'kg':'L','casas_decimais'=>'3']);
            $action=$value($x,'//main//form[@data-loading-form]/@action');
            [$status,,$headers]=$request(substr($action,strlen('/cogran/public')),$input);
            $check($status===303&&strpos($headers,'Location: /cogran/public'.$route)!==false,'Submissão via action gerado usa Service correto');
            [$status,$invalid]=$request($route.$suffix,array_replace($input,['nome'=>'']));$ix=$inspect($invalid);
            $check($status===422&&$value($ix,'//main//h1')===$expectedHeading&&$value($ix,'//main//form[@data-loading-form]/@action')===$action,'Erro de validação mantém operação e entidade');
        }
    }
    [, $body]=$request('/categorias');$x=$inspect($body);$check($value($x,'//main//table//a[2]/@href')==='/cogran/public/categorias/inativar?id=1','Link de inativação categoria');
    [, $body]=$request('/categorias/inativar?id=1');$x=$inspect($body);$check($value($x,'//main//h1')==='Inativar categoria'&&$value($x,'//main//form[@data-loading-form]/@action')==='/cogran/public/categorias/inativar?id=1','Confirmação inativação mantém entidade');
    foreach(['/categorias','/unidades-medida','/insumos'] as $route){[, $body]=$request($route);$x=$inspect($body);foreach(['/categorias','/unidades-medida','/insumos'] as $target)$check($x->query('//aside//a[@href="/cogran/public'.$target.'"]')->length===1,'Links da sidebar não se misturam');}
    foreach(['/categorias','/unidades-medida','/insumos'] as $route){[, $body]=$request($route.'?cenario=paginado');$x=$inspect($body);$href=$value($x,'//main//nav[@aria-label="Paginação"]//a/@href');$check(str_starts_with($href,'/cogran/public'.$route.'?')&&strpos($href,'pagina=2')!==false,'Paginação mantém a entidade: '.$route);}
    foreach(['/categorias/novo'=>['nome'=>'Nova categoria','descricao'=>'Cadastro HTTP'],'/unidades-medida/novo'=>['nome'=>'Nova unidade','sigla'=>'L','casas_decimais'=>'3'],'/insumos/novo'=>['nome'=>'Insumo ficticio','codigo'=>'HTTP-1','categoria_id'=>'1','unidade_medida_id'=>'1','custo_unitario'=>'12,30','saldo_inicial'=>'1,20']] as $url=>$fields){
        [, $html]=$request($url);$input=$parse($html)+$fields;[$status,,$headers]=$request($url,$input);$check($status===303&&strpos($headers,'Location: /cogran/public/')!==false,'POST válido PRG');
        $check($request($url,array_replace($input,['_csrf'=>'incorreto']))[0]===403,'CSRF por recurso');
        [$status,$html]=$request($url,array_replace($input,['nome'=>'']));$check($status===422&&strpos($html,'role="alert"')!==false,'Validação HTTP');
        $check($request($url.'?cenario=negado',$input)[0]===403,'RBAC HTTP');
    }
    [, $html]=$request('/categorias/editar?id=1');$input=$parse($html)+['nome'=>'Nome editado','descricao'=>'Descrição editada'];$check($request('/categorias/editar?id=1',$input)[0]===303,'Edição categoria HTTP');
    $check($request('/categorias/editar?id=1&cenario=conflito',$input)[0]===409,'Conflito HTTP sem sobrescrever');
    [, $html]=$request('/categorias/inativar?id=1');$check($request('/categorias/inativar?id=1',$parse($html))[0]===303,'Inativação HTTP');
    [, $html]=$request('/unidades-medida/editar?id=1');$check($request('/unidades-medida/editar?id=1',$parse($html)+['sigla'=>'kg','nome'=>'Nome corrigido','casas_decimais'=>'4'])[0]===303,'Edição unidade HTTP');
    $check($request('/categorias/editar?id=0')[0]===400,'ID inválido');$check($request('/categorias/editar?id=999')[0]===404,'ID ausente');$check($request('/categorias',[])[0]===405,'Método não permitido');
    foreach(['/assets/js/modules/cadastro-insumos.js','/assets/css/app.css','/assets/img/project-mark.svg'] as $asset)$check($request($asset)[0]===200,'Asset local');
    foreach(['/login','/dashboard'] as $outside)$check($request($outside)[0]===404,'Fixture não despacha rotas fora do M2');
    echo "M2 HTTP isolado: $checks verificações aprovadas; sem MariaDB.\n";
}catch(Throwable $e){fwrite(STDERR,'M2 HTTP isolado: falha '.(get_class($e)===RuntimeException::class?$e->getMessage():get_class($e)).".\n");$exit=1;}
finally{if(is_resource($process)){proc_terminate($process);proc_close($process);}}
exit($exit);
