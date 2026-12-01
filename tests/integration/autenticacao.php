<?php
declare(strict_types=1);
// Integração isolada em SQLite em memória. Não acessa config/database.php.
require dirname(__DIR__, 2) . '/app/Core/Autoload.php';

use Cogran\Services\AutenticacaoService;
use Cogran\Services\AutorizacaoService;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Repositories\CargoPermissaoRepository;
use Cogran\Controllers\AuthController;

final class TestAuthPDO extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        // SQLite não oferece bloqueio de linha. Concorrência exige teste MariaDB.
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}
$pdo = new TestAuthPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec('CREATE TABLE cargo (id INTEGER PRIMARY KEY,nome TEXT,ativo INTEGER);
CREATE TABLE usuario (id INTEGER PRIMARY KEY,nome TEXT,login TEXT UNIQUE,senha_hash TEXT,cargo_id INTEGER REFERENCES cargo(id),ativo INTEGER,troca_senha_obrigatoria INTEGER,tentativas_falhas INTEGER,bloqueado_ate TEXT);
CREATE TABLE sessao (id INTEGER PRIMARY KEY,token_hash TEXT UNIQUE,usuario_id INTEGER REFERENCES usuario(id),iniciada_em TEXT,ultima_atividade_em TEXT,expira_em TEXT,encerrada_em TEXT,motivo_encerramento TEXT);
CREATE TABLE senha_historico (id INTEGER PRIMARY KEY,usuario_id INTEGER REFERENCES usuario(id),senha_hash TEXT,criado_em TEXT);
CREATE TABLE auditoria (id INTEGER PRIMARY KEY,data_hora_utc TEXT,usuario_id INTEGER,acao TEXT,entidade TEXT,resultado TEXT,origem TEXT);
CREATE TABLE permissao (id INTEGER PRIMARY KEY,codigo TEXT);
CREATE TABLE cargo_permissao (cargo_id INTEGER,permissao_id INTEGER,escopo TEXT);');
$pdo->exec("INSERT INTO cargo VALUES (1,'Perfil fictício',1); INSERT INTO permissao VALUES (1,'visualizar_dashboard'); INSERT INTO cargo_permissao VALUES (1,1,'REDUZIDO')");
$password = bin2hex(random_bytes(12));
$pdo->prepare('INSERT INTO usuario VALUES (1,?,?,?,?,1,1,0,NULL)')->execute(['Pessoa fictícia','teste',password_hash($password,PASSWORD_DEFAULT),1]);
$policy = require dirname(__DIR__, 2) . '/config/auth.php';
$now = 2000000000;
$auth = new AutenticacaoService($pdo, $policy, static function () use (&$now): int { return $now; });
$checks = 0;
function verify(bool $ok, string $label): void {
    global $checks;
    if (!$ok) { throw new RuntimeException('Falhou: ' . $label); }
    $checks++;
}
verify($auth->login('inexistente',$password) === null,'usuário inexistente');
verify($policy['tentativas'] === 5 && $policy['bloqueio_segundos'] === 900, 'AUT04: cinco falhas e quinze minutos');
verify($policy['inatividade_segundos'] === 1800 && $policy['duracao_maxima_segundos'] === 43200, 'AUT05: trinta minutos e doze horas');
verify($auth->login("teste' OR 1=1 --",$password) === null, 'RF001: SQL Injection não autentica');
for($i=0;$i<2;$i++) $auth->login('teste','incorreta');
$earlyToken=$auth->login('teste',$password);
verify(is_string($earlyToken) && (int)$pdo->query('SELECT tentativas_falhas FROM usuario')->fetchColumn()===0, 'AUT04: sucesso interrompe sequência de falhas');
$auth->logout($earlyToken);
for($i=1;$i<=5;$i++) {
    verify($auth->login('teste','incorreta')===null,'AUT04: senha inválida');
    verify((int)$pdo->query('SELECT tentativas_falhas FROM usuario')->fetchColumn()===$i,'AUT04: contador consecutivo');
    if($i<5) verify($pdo->query('SELECT bloqueado_ate FROM usuario')->fetchColumn()===null,'AUT04: primeiras quatro falhas não bloqueiam');
}
verify($pdo->query('SELECT bloqueado_ate FROM usuario')->fetchColumn()!==null,'bloqueio persistido');
$blockedUntil=$pdo->query('SELECT bloqueado_ate FROM usuario')->fetchColumn();
verify($blockedUntil===gmdate('Y-m-d H:i:s',$now+900),'AUT04: prazo exato do bloqueio');
verify($auth->login('teste',$password)===null,'bloqueio recusa senha correta');
$now += 899;
verify($auth->login('teste',$password)===null,'AUT04: bloqueio permanece até quinze minutos');
verify($pdo->query('SELECT bloqueado_ate FROM usuario')->fetchColumn()===$blockedUntil,'AUT04: tentativa durante bloqueio não estende prazo');
$now++;
$token=$auth->login('teste',$password);
verify(is_string($token),'login após bloqueio expirar');
verify($pdo->query('SELECT token_hash FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn()===hash('sha256',$token),'somente hash do token');
verify($auth->current($token)->trocaObrigatoria,'troca obrigatória preservada');
verify((int)$pdo->query('SELECT tentativas_falhas FROM usuario')->fetchColumn()===0,'contador reiniciado');
verify($auth->current(str_repeat('a',64))===null,'token não cadastrado recusado');
$permissions=(new CargoPermissaoRepository($pdo))->forUser(1);
verify(!AutorizacaoService::allows($permissions,'gerenciar_usuarios'),'permissão ausente negada');
verify(!AutorizacaoService::allows($permissions,'visualizar_dashboard'),'escopo restrito não autoriza consulta irrestrita');
verify(AutorizacaoService::allows($permissions,'visualizar_dashboard','REDUZIDO'),'escopo permitido');
verify(!AutorizacaoService::allows($permissions,'visualizar_dashboard','CONSUMO'),'escopo diferente negado');
$auth->denied(1,'gerenciar_usuarios');
verify((int)$pdo->query("SELECT COUNT(*) FROM auditoria WHERE acao='ACESSO_NEGADO' AND resultado='NEGADO' AND entidade='gerenciar_usuarios'")->fetchColumn()===1,'RN018/RN019: negação auditada');
$pdo->exec("UPDATE cargo_permissao SET escopo='CONSUMO'");
$nextPermissions=(new CargoPermissaoRepository($pdo))->forUser(1);
verify(!AutorizacaoService::allows($nextPermissions,'visualizar_dashboard','REDUZIDO') && AutorizacaoService::allows($nextPermissions,'visualizar_dashboard','CONSUMO'),'AUT09: novo escopo na próxima consulta');
$pdo->exec('DELETE FROM cargo_permissao'); // Somente fixture SQLite em memória.
verify((new CargoPermissaoRepository($pdo))->forUser(1)===[],'AUT07/AUT09: revogação sem cache');
$newPassword=bin2hex(random_bytes(12));
verify(!$auth->changePassword($token,'incorreta',$newPassword),'senha atual inválida');
verify((int)$pdo->query('SELECT tentativas_falhas FROM usuario')->fetchColumn()===1,'RF007 A1: senha atual incorreta conta falha');
verify($auth->passwordErrors()!==[],'RF007: mensagem de falha disponível');
verify(!$auth->changePassword($token,$password,$password),'reutilização recusada');
verify(!$auth->changePassword($token,$password,'curta'),'senha curta recusada');
verify((int)$pdo->query('SELECT tentativas_falhas FROM usuario')->fetchColumn()===0,'AUT04: senha atual correta reinicia contador');
verify(!$auth->changePassword($token,$password,'password123!'),'AUT03: senha comum recusada na troca');
verify(!$auth->changePassword($token,$password,str_repeat("\xc3\xa9",9)),'AUT03: nove caracteres multibyte recusados');
$secondToken=$auth->login('teste',$password);
verify($auth->changePassword($token,$password,$newPassword),'troca aceita');
verify($auth->current($token)===null && $auth->current($secondToken)===null,'troca encerra todas as sessões');
verify($auth->login('teste',$password)===null,'senha antiga recusada');
$token=$auth->login('teste',$newPassword);
verify(!$auth->current($token)->trocaObrigatoria,'troca obrigatória concluída');
verify(!$auth->changePassword($token,$newPassword,$password),'histórico impede reutilização');
$auth->logout($token);
verify($auth->current($token)===null,'logout invalida sessão');
verify($pdo->query('SELECT motivo_encerramento FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn()==='LOGOUT','motivo logout');
$token=$auth->login('teste',$newPassword);
$now += $policy['inatividade_segundos'];
verify($auth->current($token)===null,'expiração por inatividade');
verify($pdo->query('SELECT motivo_encerramento FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn()==='INATIVIDADE','motivo inatividade');
$token=$auth->login('teste',$newPassword);
for($i=0;$i<(int)ceil($policy['duracao_maxima_segundos']/($policy['inatividade_segundos']-1));$i++) {
    $now += $policy['inatividade_segundos']-1;
    $auth->current($token);
}
verify($auth->current($token)===null,'duração máxima mesmo com atividade');
verify($pdo->query('SELECT motivo_encerramento FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn()==='DURACAO_MAXIMA','motivo duração máxima');
$token=$auth->login('teste',$newPassword);
$pdo->exec('UPDATE usuario SET ativo=0');
verify($auth->current($token)===null,'desativação revoga sessão');
verify($auth->login('teste',$newPassword)===null,'conta inativa');
$pdo->exec('UPDATE usuario SET ativo=1; UPDATE cargo SET ativo=0');
verify($auth->login('teste',$newPassword)===null,'cargo inativo');
$pdo->exec('UPDATE cargo SET ativo=1');
verify((int)$pdo->query('SELECT COUNT(*) FROM usuario')->fetchColumn()===1,'AUT10: nenhuma exclusão física');
$token=$auth->login('teste',$newPassword);
$oldestPassword=$newPassword;
$passwordChain=[];
for($i=0;$i<5;$i++) {
    $nextPassword=bin2hex(random_bytes(12));
    verify($auth->changePassword($token,$newPassword,$nextPassword),'RF007: rotação do histórico');
    $newPassword=$nextPassword;$passwordChain[]=$nextPassword;$token=$auth->login('teste',$newPassword);
}
verify(!$auth->changePassword($token,$newPassword,$passwordChain[0]),'RF007 A3: quinta senha mais recente recusada');
verify($auth->changePassword($token,$newPassword,$oldestPassword),'RF007 A3: sexta senha já saiu da janela de cinco');
$newPassword=$oldestPassword;$token=$auth->login('teste',$newPassword);
for($i=1;$i<=5;$i++) {
    verify(!$auth->changePassword($token,'senha-atual-incorreta',bin2hex(random_bytes(12))),'RF007 A1: falha da senha atual');
    verify((int)$pdo->query('SELECT tentativas_falhas FROM usuario')->fetchColumn()===$i,'RF007/AUT04: contador compartilhado');
}
verify($auth->current($token)===null && $auth->login('teste',$newPassword)===null,'RF007/AUT04: bloqueio não pode ser contornado por sessão aberta');
$now+=900;
verify(is_string($auth->login('teste',$newPassword)),'RF007/AUT04: bloqueio expira');
$_SESSION=[];
verify(!CsrfMiddleware::valid('x'),'CSRF ausente');
$csrf=CsrfMiddleware::token();
verify(CsrfMiddleware::valid($csrf) && !CsrfMiddleware::valid([]) && !CsrfMiddleware::valid('x'),'CSRF compara token e tipo');
$audit=json_encode($pdo->query('SELECT * FROM auditoria')->fetchAll());
verify(strpos($audit,$password)===false && strpos($audit,$newPassword)===false && strpos($audit,$token)===false,'auditoria sem segredos');
$events=$pdo->query('SELECT DISTINCT acao FROM auditoria')->fetchAll(PDO::FETCH_COLUMN);
verify(in_array('LOGIN_BLOQUEIO',$events,true) && in_array('LOGIN_SUCESSO',$events,true) && in_array('SENHA_ALTERACAO',$events,true),'eventos auditados');
verify($pdo->query('SELECT COUNT(*) FROM auditoria WHERE origem IS NULL')->fetchColumn()==0,'RF001: origem presente');
$guardToken=$auth->login('teste',$newPassword);
$controller=new AuthController('/cogran/public',$policy,$auth);
$guardCheck=static function(string $method,array $session,array $post,int $status,string $entity,?int $userId) use($controller,$pdo,$password,$newPassword,$guardToken): void {
    $_SESSION=$session;$_POST=$post;
    $before=(int)$pdo->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();
    http_response_code(200);ob_start();
    try {$controller->$method();$body=ob_get_contents();} finally {ob_end_clean();}
    verify(http_response_code()===$status,'RN019: barreira retorna status esperado');
    verify((int)$pdo->query('SELECT COUNT(*) FROM auditoria')->fetchColumn()===$before+1,'RN019: negativa registrada');
    $event=$pdo->query('SELECT * FROM auditoria ORDER BY id DESC LIMIT 1')->fetch();
    verify($event['acao']==='ACESSO_NEGADO' && $event['resultado']==='NEGADO' && $event['entidade']===$entity && ($event['usuario_id']===null ? null : (int)$event['usuario_id'])===$userId,'RN019: identificação da barreira e ator');
    $serialized=json_encode($event);
    verify(strpos($serialized,$password)===false && strpos($serialized,$newPassword)===false && strpos($serialized,$guardToken)===false,'RN045: auditoria sem segredos');
};
$guardCheck('login',[],[],403,'csrf',null);
$guardCheck('logout',[],[],403,'csrf',null);
$guardCheck('dashboard',[],[],303,'rota_privada',null);
$guardCheck('passwordForm',[],[],303,'rota_privada',null);
$guardCheck('renew',[],[],403,'csrf',null);
$guardCheck('renew',['csrf'=>'token-local'],['_csrf'=>'token-local'],401,'renovar_sessao',null);
$guardCheck('changePassword',['csrf'=>'token-local'],['_csrf'=>'token-local'],303,'rota_privada',null);
$lastActivity=$pdo->query('SELECT ultima_atividade_em FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn();
$now+=30;
$guardCheck('login',['auth_token'=>$guardToken],['senha'=>'entrada-nao-auditavel'],403,'csrf',1);
verify($pdo->query('SELECT ultima_atividade_em FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn()===$lastActivity,'RN019: negativa CSRF não renova sessão');
verify($auth->current($guardToken)!==null,'RN019: negativa CSRF não executa logout ou troca');
$count=(int)$pdo->query('SELECT COUNT(*) FROM sessao')->fetchColumn();
$pdo->exec('DROP TABLE auditoria'); // Exclusivamente na base SQLite em memória criada acima.
try { $auth->login('teste',$newPassword); throw new RuntimeException('Auditoria falhou sem abortar login'); }
catch(PDOException $expected) { verify((int)$pdo->query('SELECT COUNT(*) FROM sessao')->fetchColumn()===$count,'rollback quando auditoria falha'); }
$_SESSION=[];$_POST=[];
ob_start();
try {$controller->login();throw new RuntimeException('Negativa ignorou falha da auditoria');}
catch(PDOException $expected) {verify(ob_get_length()===0,'RN019: falha da auditoria não é silenciada');}
finally {ob_end_clean();}
echo "Autenticação isolada: $checks verificações aprovadas. Sem acesso ao MariaDB.\n";
