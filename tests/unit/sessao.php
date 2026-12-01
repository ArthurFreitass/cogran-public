<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Core\Session;
use Cogran\Middleware\CsrfMiddleware;
// Sessão CLI em diretório temporário. Nenhum token/ID é impresso.
session_save_path(sys_get_temp_dir());
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
// Atacante fornece um ID sintaticamente válido, mas nunca emitido pelo handler.
$forged=bin2hex(random_bytes(20));
session_id($forged);
$_COOKIE['COGRANSESSID']=['invalido'];
Session::start('/cogran/public');
$check(session_id()!==$forged,'Strict mode rejeita fixation');
$check(!isset($_COOKIE['COGRANSESSID']),'Cookie malformado descartado');
$check(ini_get('session.use_trans_sid')==='0' && ini_get('session.use_only_cookies')==='1' && ini_get('session.use_strict_mode')==='1','Flags seguras');
$check((int)ini_get('session.gc_maxlifetime')===43200,'Coleta nativa não antecipa AUT05');
$before=session_id();
$_SESSION['teste']='x';
$oldCsrf=CsrfMiddleware::token();
Session::renew();
$check($before!==session_id() && !isset($_SESSION['teste']) && !CsrfMiddleware::valid($oldCsrf),'Regeneração e rotação de CSRF');
$cookie=session_get_cookie_params();
$check($cookie['httponly'] && $cookie['samesite']==='Lax' && $cookie['path']==='/cogran/public/','Cookie protegido');
Session::destroy();
$check(session_status()!==PHP_SESSION_ACTIVE && $_SESSION===[],'Sessão encerrada');
$check($before!==session_id(),'Identificador removido no encerramento');
$_SERVER['HTTPS']='on';Session::start('/cogran/public');
$check(session_get_cookie_params()['secure'],'HTTPS exige Secure');Session::destroy();
unset($_SERVER['HTTPS']);Session::start('/cogran/public');
$check(!session_get_cookie_params()['secure'],'HTTP local continua funcionando');Session::destroy();
echo "Sessão PHP: $checks verificações de regeneração, fixation, cookie e encerramento aprovadas.\n";
