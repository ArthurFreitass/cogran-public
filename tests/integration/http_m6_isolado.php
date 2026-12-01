<?php
declare(strict_types=1);
namespace Cogran\Core {final class Database {public static function connect(): \PDO {throw new \RuntimeException('Fixture M6 sem conexão externa.');}}}
namespace {
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
ini_set('zend.exception_ignore_args','1');
$fixture=getenv('COGRAN_M6_FIXTURE_DB');$dir=is_string($fixture)?realpath(dirname($fixture)):false;$temp=realpath(sys_get_temp_dir());
if(!$dir||!$temp||strcasecmp(dirname($dir),$temp)!==0||!preg_match('/\Acogran-m6-http-[a-f0-9]{32}\z/',basename($dir))||basename($fixture)!=='fixture.sqlite'){http_response_code(503);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/__health_m6'){echo 'm6-isolado';exit;}
if(str_starts_with($path,'/cogran/public/assets/')){$root=realpath(dirname(__DIR__,2).'/public/assets');$asset=realpath($root.'/'.substr($path,22));if($asset&&str_starts_with($asset,$root.DIRECTORY_SEPARATOR)&&is_file($asset)){$types=['css'=>'text/css','js'=>'text/javascript','png'=>'image/png','svg'=>'image/svg+xml'];header('Content-Type: '.($types[pathinfo($asset,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($asset);exit;}http_response_code(404);exit;}
require __DIR__.'/../support/memoria_m6.php';\Cogran\Core\ErrorHandler::register();
if(!is_file($fixture)){[$initial]=memoriaM6();$initial->prepare('UPDATE insumo SET nome=? WHERE id=1')->execute(['=EXEMPLO SINTÉTICO']);$initial->exec('VACUUM INTO '.$initial->quote($fixture));$initial=null;}
$p=new MemoriaM1PDO('sqlite:'.$fixture,null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);$p->exec('PRAGMA foreign_keys=ON');$p->sqliteCreateCollation('COGRAN_CI',static fn(string $a,string $b):int=>strcasecmp(rtrim($a),rtrim($b)));
$policy=require dirname(__DIR__,2).'/config/auth.php';$profile=$_COOKIE['m6_profile']??'admin';$roles=['admin'=>1,'gestor'=>4,'auditor'=>7,'supervisor'=>6,'operador'=>5,'sem_sessao'=>1];$actor=m4User($p,$roles[$profile]??5);
$password=bin2hex(random_bytes(16));$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$actor]);$q=$p->prepare('SELECT login FROM usuario WHERE id=?');$q->execute([$actor]);$authService=new \Cogran\Services\AutenticacaoService($p,$policy);$_SESSION=['auth_token'=>$authService->login($q->fetchColumn(),$password),'csrf'=>str_repeat('6',64)];unset($password);
$ticketFile=$dir.'/current-'.$actor.'.json';if(is_file($ticketFile))$_SESSION['m6_ticket']=json_decode(file_get_contents($ticketFile),true);if($profile==='sem_sessao')unset($_SESSION['auth_token']);
define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
foreach(['pdo'=>$p,'authService'=>$authService] as $name=>$value){$r=new \ReflectionProperty(\Cogran\Controllers\M2Controller::class,$name);$r->setAccessible(true);$r->setValue($files,$value);}
$r=new \ReflectionProperty(\Cogran\Controllers\ImportacaoController::class,'importDirectory');$r->setAccessible(true);$r->setValue($files,$dir.'/stage');
header('Cache-Control: no-store');try{$router->dispatch();}finally{if(isset($_SESSION['m6_ticket']))file_put_contents($ticketFile,json_encode($_SESSION['m6_ticket'],JSON_THROW_ON_ERROR));}
}
