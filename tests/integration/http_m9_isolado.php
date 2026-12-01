<?php
declare(strict_types=1);
namespace Cogran\Core {final class Database {public static function connect(): \PDO {throw new \RuntimeException('Fixture M9 sem conexão externa.');}}}
namespace {
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
ini_set('zend.exception_ignore_args','1');$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/__health_m9'){echo 'm9-isolado';exit;}
$fixture=getenv('COGRAN_M9_FIXTURE_DB');$dir=is_string($fixture)?realpath(dirname($fixture)):false;$temp=realpath(sys_get_temp_dir());
if(!$dir||!$temp||strcasecmp(dirname($dir),$temp)!==0||!preg_match('/\Acogran-m9-http-[a-f0-9]{32}\z/',basename($dir))||basename($fixture)!=='fixture.sqlite'){http_response_code(503);exit;}
if(str_starts_with($path,'/cogran/public/assets/')){$root=realpath(dirname(__DIR__,2).'/public/assets');$file=realpath($root.'/'.substr($path,22));if($file&&str_starts_with($file,$root.DIRECTORY_SEPARATOR)&&is_file($file)){$types=['css'=>'text/css','js'=>'text/javascript','png'=>'image/png','svg'=>'image/svg+xml'];header('Content-Type: '.($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;}http_response_code(404);exit;}
require __DIR__.'/../support/memoria_m9.php';\Cogran\Core\ErrorHandler::register();
if(!is_file($fixture)){[$initial,,$policy]=memoriaM9();$initial->exec('VACUUM INTO '.$initial->quote($fixture));$initial=null;}
$p=new MemoriaM1PDO('sqlite:'.$fixture,null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);$p->exec('PRAGMA foreign_keys=ON');$p->sqliteCreateCollation('COGRAN_CI',static fn($a,$b)=>strcasecmp($a,$b));$p->sqliteCreateFunction('CONCAT',static fn(...$v)=>in_array(null,$v,true)?null:implode('',$v));
session_save_path($dir);session_name('m9_fixture');session_start();
$policy=require dirname(__DIR__,2).'/config/auth.php';$roles=['admin'=>1,'gestor'=>4,'operador'=>5,'supervisor'=>6,'auditor'=>7,'sem_sessao'=>1];$profile=$_COOKIE['m9_profile']??'admin';$actor=m4User($p,$roles[$profile]??5);
$password=bin2hex(random_bytes(16));$p->prepare('UPDATE usuario SET senha_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$actor]);$q=$p->prepare('SELECT login FROM usuario WHERE id=?');$q->execute([$actor]);$authService=new \Cogran\Services\AutenticacaoService($p,$policy);$_SESSION['auth_token']=$authService->login($q->fetchColumn(),$password);$_SESSION['csrf']=str_repeat('9',64);unset($password);if($profile==='sem_sessao')unset($_SESSION['auth_token']);
define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
foreach([$reports,$panel,$administration,$auditing] as $controller)foreach(['pdo'=>$p,'authService'=>$authService] as $field=>$value){$r=new \ReflectionProperty(\Cogran\Controllers\M2Controller::class,$field);$r->setAccessible(true);$r->setValue($controller,$value);}
header('Cache-Control: no-store');header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'");$router->dispatch();
}
