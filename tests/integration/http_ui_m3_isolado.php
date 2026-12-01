<?php
declare(strict_types=1);
// Servidor exclusivo de UI: falha fechada se faltar injeção, nunca conecta ao principal.
namespace Cogran\Core {
    final class Database { public static function connect(): \PDO { throw new \RuntimeException('Fixture UI sem conexão externa.'); } }
}
namespace {
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/__health_ui_m3'){echo 'ui-m3-isolado';exit;}
if(str_starts_with($path,'/cogran/public/assets/')){
    $root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.substr($path,22));
    if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){
        $types=['css'=>'text/css','js'=>'text/javascript','png'=>'image/png','svg'=>'image/svg+xml'];
        header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;
    }http_response_code(404);exit;
}
$allowed=['/alterar-senha','/usuarios/novo','/insumos/novo','/insumos/consulta','/categorias/novo','/movimentacoes','/movimentacoes/entrada','/movimentacoes/detalhes','/movimentacoes/saida','/movimentacoes/saida/detalhes','/movimentacoes/perda','/movimentacoes/devolucao','/movimentacoes/consumo','/movimentacoes/estorno','/movimentacoes/historico','/movimentacoes/historico/detalhes'];
$relative=substr($path,strlen('/cogran/public'));
if(!str_starts_with($path,'/cogran/public/')||!in_array($relative,$allowed,true)){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m3_integrado.php';
\Cogran\Core\ErrorHandler::register();[$p,$password,$policy]=memoriaM3Integrado();
$fixtureAuth=new \Cogran\Services\AutenticacaoService($p,$policy);$_SESSION=['auth_token'=>$fixtureAuth->login('admin-fixture',$password),'csrf'=>str_repeat('1',64)];
$item2=saldoFicticioSaidas($p,'0.0000');
$p->prepare('UPDATE insumo SET codigo=?,nome=? WHERE id=?')->execute(['UI-FICTICIO-2','Material fictício para revisão de interface',$item2]);
$key=$_SESSION['csrf'];$clock=static fn():string=>gmdate('Y-m-d').' 12:00:00';
$service=new \Cogran\Services\MovimentacaoService($p,$policy,null,$clock);$f=$service->form(1,1,$key,'SAIDA');
$origin=$service->exit(1,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','quantidade'=>'4','motivo_movimentacao_id'=>'2','documento'=>'UI-ORIGEM-FICTICIA','ocorrencia'=>$f['localNow']],$key);
$scenario=$_GET['cenario']??($_COOKIE['ui_dataset']??'sem_causa');
if($scenario==='sem_causa')$p->exec('UPDATE motivo_movimentacao SET ativo=0 WHERE id=3');
if($scenario==='sem_motivo')$p->exec('UPDATE motivo_movimentacao SET ativo=0 WHERE id=2');
if($scenario==='similar'){
    $complementSvc=new \Cogran\Services\MovimentacaoComplementarService($p,$policy);
    $f=$complementSvc->form(1,'PERDA',1,null,$key);
    $complementSvc->register(1,'PERDA',['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','quantidade'=>'1','motivo_movimentacao_id'=>'3','justificativa'=>'Perda fictícia anterior','ocorrencia'=>$f['localNow']],$key);
}
if($scenario==='muitos'){
    for($n=0;$n<25;$n++){
        $f=$service->form(1,$item2,$key);
        $service->entry(1,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$item2,'quantidade'=>'0.01','documento'=>'UI-REFERENCIA-LONGA-'.str_pad((string)$n,3,'0',STR_PAD_LEFT),'fornecedor'=>'Fornecedor fictício com nome longo para revisão da tabela','ocorrencia'=>$f['localNow']],$key);
    }
}
if(($_GET['perfil']??'')==='operador'){
    $p->exec('INSERT INTO cargo_permissao VALUES(2,11,NULL)');$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute([password_hash($password,PASSWORD_DEFAULT)]);
    $f=$service->form(2,1,$key,'SAIDA');$service->exit(2,['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','quantidade'=>'0.5','motivo_movimentacao_id'=>'2','documento'=>'UI-OPERADOR','ocorrencia'=>$f['localNow']],$key);
    $_SESSION['auth_token']=$fixtureAuth->login('consulta-fixture',$password);
}
if($scenario==='sucesso')$_SESSION['entrada_feedback']='Movimentação fictícia registrada com sucesso.';
define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $name=>$value){
    $field=new \ReflectionProperty(\Cogran\Controllers\M2Controller::class,$name);$field->setAccessible(true);
    foreach([$catalogs,$items,$operations,$movements,$complement,$history] as $controller)$field->setValue($controller,$value);
}
$field=new \ReflectionProperty(\Cogran\Controllers\AuthController::class,'service');$field->setAccessible(true);$field->setValue($auth,$fixtureAuth);
foreach(['authService'=>$fixtureAuth,'userService'=>new \Cogran\Services\UsuarioService($p,$policy)] as $name=>$value){$field=new \ReflectionProperty(\Cogran\Controllers\UsuarioController::class,$name);$field->setAccessible(true);$field->setValue($users,$value);}
$router->dispatch();
}
