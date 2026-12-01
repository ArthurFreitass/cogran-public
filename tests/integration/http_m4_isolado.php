<?php
declare(strict_types=1);
namespace Cogran\Core {
    final class Database {public static function connect(): \PDO {throw new \RuntimeException('Fixture M4 sem conexão externa.');}}
}
namespace {
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/__health_m4'){echo 'm4-isolado';exit;}
if(str_starts_with($path,'/cogran/public/assets/')){
    $root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.substr($path,22));
    if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){$types=['css'=>'text/css','js'=>'text/javascript','png'=>'image/png','svg'=>'image/svg+xml'];header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;}http_response_code(404);exit;
}
if(!str_starts_with($path,'/cogran/public/')){http_response_code(404);exit;}
$fixture=getenv('COGRAN_M4_FIXTURE_DB');$dir=is_string($fixture)?realpath(dirname($fixture)):false;$temp=realpath(sys_get_temp_dir());
if(!$dir||!$temp||strcasecmp(dirname($dir),$temp)!==0||!str_starts_with(basename($dir),'cogran-m4-http-')||basename($fixture)!=='fixture.sqlite'){http_response_code(503);echo 'Fixture isolada não identificada.';exit;}
require __DIR__.'/../support/memoria_m4.php';\Cogran\Core\ErrorHandler::register();
if(!is_file($fixture)){
    [$initial,,$policy]=memoriaM4();$key=str_repeat('1',64);$iv=new \Cogran\Services\InventarioService($initial,$policy);$operator=m4User($initial,5);
    $initial->exec("INSERT INTO cargo VALUES(8,'Solicitante próprio fictício',1); INSERT INTO cargo_permissao VALUES(8,33,NULL);");
    $initial->prepare("INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES('Solicitante restrito fictício','proprio-fixture',?,8,1,0,'2026-01-01')")->execute([password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT)]);
    $in=m4OpenInput($iv,1,$key,['responsaveis'=>[(string)$operator]]);$id=$iv->open(1,$in,$key);
    for($n=0;$n<2;$n++){$f=$iv->countForm($operator,$id,$key);$item=(int)$f['items'][0]['id'];$iv->count($operator,$id,['_versao'=>$f['version'],'contagens'=>[(string)$item=>['quantidade'=>'10','observacao'=>'Registro fictício <script>window.m4Xss=1</script>']]],$key);}
    $f=$iv->closeForm(1,$id,$key);$iv->close(1,$id,['_versao'=>$f['version'],'confirmar'=>'1'],$key);$divergence=(int)$initial->query('SELECT id FROM divergencia')->fetchColumn();
    $adj=new \Cogran\Services\AjusteService($initial,$policy);$f=$adj->newForm($operator,$divergence,null,$key);$adj->request($operator,['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>(string)$divergence,'insumo_id'=>'1','quantidade'=>'-2.50','causa_divergencia_id'=>'1','motivo'=>'Solicitação fictícia','justificativa_quantidade'=>'','confirmar'=>'1'],$key);
    $f=$adj->newForm(1,null,1,$key);$adj->request(1,['_versao'=>$f['version'],'_operacao'=>$f['operation'],'divergencia_id'=>'','insumo_id'=>'1','quantidade'=>'1','causa_divergencia_id'=>'1','motivo'=>'Pedido fictício do administrador','justificativa_quantidade'=>'Teste de segregação fictício','confirmar'=>'1'],$key);
    $iv->open(1,m4OpenInput($iv,1,$key,['responsaveis'=>[(string)$operator]]),$key);saldoFicticioSaidas($initial,'0.0000');
    $initial->exec('VACUUM INTO '.$initial->quote($fixture));$initial=null;
}
$p=new MemoriaM1PDO('sqlite:'.$fixture,null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);$p->exec('PRAGMA foreign_keys=ON');$policy=require dirname(__DIR__,2).'/config/auth.php';
$p->sqliteCreateCollation('COGRAN_CI',static function(string $a,string $b):int{$normalize=static fn(string $s):string=>strtolower((string)iconv('UTF-8','ASCII//TRANSLIT//IGNORE',mb_strtolower(rtrim($s),'UTF-8')));return strcmp($normalize($a),$normalize($b));});
if(($_COOKIE['m4_profile']??'')==='sem_estrutura'){
    [$p,,$policy]=memoriaM3Integrado();
    $p->exec("INSERT INTO permissao VALUES(30,'realizar_inventario'); INSERT INTO cargo_permissao VALUES(1,30,NULL);");
}
$profile=$_COOKIE['m4_profile']??'admin';$roles=['admin'=>1,'gestor'=>4,'operador'=>5,'supervisor'=>6,'auditor'=>7,'negado'=>2,'sem_estrutura'=>1,'proprias'=>8,'sem_sessao'=>1];$role=$roles[$profile]??2;$actor=m4User($p,$role);
$password=bin2hex(random_bytes(24));$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$actor]);$q=$p->prepare('SELECT login FROM usuario WHERE id=?');$q->execute([$actor]);$login=$q->fetchColumn();$fixtureAuth=new \Cogran\Services\AutenticacaoService($p,$policy);
$_SESSION=['auth_token'=>$fixtureAuth->login($login,$password),'csrf'=>str_repeat('1',64)];unset($password);
if($profile==='sem_sessao')unset($_SESSION['auth_token']);
define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
foreach(['pdo'=>$p,'authService'=>$fixtureAuth] as $name=>$value){$field=new \ReflectionProperty(\Cogran\Controllers\M2Controller::class,$name);$field->setAccessible(true);foreach([$inventories,$adjustments,$history,$movements,$complement] as $controller)$field->setValue($controller,$value);}
$field=new \ReflectionProperty(\Cogran\Controllers\AuthController::class,'service');$field->setAccessible(true);$field->setValue($auth,$fixtureAuth);
header('Cache-Control: no-store');header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'");
$router->dispatch();
}
