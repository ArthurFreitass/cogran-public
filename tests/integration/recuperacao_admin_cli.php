<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/support/memoria_m1.php';
require dirname(__DIR__,2).'/scripts/lib/RecuperacaoAdmin.php';
$checks=0;
$check=static function(bool $ok) use (&$checks): void { if (!$ok) throw new RuntimeException('Falha no teste isolado de recuperação.'); $checks++; };
$snapshot=static function(PDO $p): array { $out=[]; foreach (['usuario','cargo','cargo_permissao','senha_historico','sessao','auditoria'] as $t) $out[$t]=$p->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll(); return $out; };
[$p,$old,$policy]=memoriaM1(); $s=new RecuperacaoAdmin($p,$policy);
$before=$snapshot($p);
$check(count($s->contas())===1 && $s->selecionar(1)['login']==='admin-fixture');
$check($before===$snapshot($p));
$p->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria) VALUES(?,?,?,2,1,0)')->execute(['Outro fictício','outro',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
foreach ([999,2] as $id) { try {$s->selecionar($id); $check(false);} catch (DomainException $e) {$check(true);} }
$new=bin2hex(random_bytes(16));
foreach ([[$new,'diferente','REDEFINIR 1'],['curta','curta','REDEFINIR 1'],[$new,$new,''],[$old,$old,'REDEFINIR 1']] as $args) {
    $before=$snapshot($p); $rejected=false;
    try {$s->executar(1,'admin-fixture',...$args);} catch (DomainException $e) {$rejected=true;}
    $check($rejected); $check($before===$snapshot($p) && !$p->inTransaction());
}
foreach (['INSERT INTO senha_historico','UPDATE usuario SET senha_hash','UPDATE sessao','INSERT INTO auditoria'] as $failure) {
    $before=$snapshot($p); $p->falharSql=$failure; $rejected=false;
    try {$s->executar(1,'admin-fixture',$new,$new,'REDEFINIR 1');} catch (PDOException $e) {$rejected=true;}
    $p->falharSql=null; $check($rejected); $check(!$p->inTransaction() && $before===$snapshot($p));
}
$auth=new \Cogran\Services\AutenticacaoService($p,$policy);
$token=$auth->login('admin-fixture',$old); $closed=$auth->login('admin-fixture',$old); $auth->logout($closed);
$p->exec("UPDATE usuario SET tentativas_falhas=5,bloqueado_ate='2099-01-01 00:00:00' WHERE id=1");
$before=$snapshot($p); ob_start(); $s->executar(1,'admin-fixture',$new,$new,'REDEFINIR 1'); $output=ob_get_clean();
$after=$snapshot($p); $row=$after['usuario'][0];
$check(password_verify($new,$row['senha_hash']) && !password_verify($old,$row['senha_hash']));
$check((int)$row['troca_senha_obrigatoria']===1);
$copy=$row; foreach (['senha_hash','troca_senha_obrigatoria'] as $k) $copy[$k]=$before['usuario'][0][$k];
$check($copy===$before['usuario'][0]); $check($after['usuario'][1]===$before['usuario'][1]);
$check($after['cargo']===$before['cargo'] && $after['cargo_permissao']===$before['cargo_permissao']);
$check($after['sessao'][0]['motivo_encerramento']==='SENHA_ALTERADA');
$check($after['sessao'][1]===$before['sessao'][1]);
$audit=end($after['auditoria']); $meta=json_decode($audit['valores_posteriores'],true);
$check($audit['usuario_id']===null && $audit['entidade_id']==='1' && $audit['acao']==='SENHA_RECUPERACAO_CLI' && $audit['origem']==='CLI');
$check($meta['sessoes_revogadas']===1 && $meta['troca_senha_obrigatoria']===1);
$check($audit['data_hora_utc']===$after['sessao'][0]['encerrada_em']);
$check(array_slice($after['auditoria'],0,count($before['auditoria']))===$before['auditoria']);
foreach ([$old,$new,$token,$row['senha_hash']] as $secret) $check(strpos(json_encode($audit).$output,$secret)===false);
$check(count($after['senha_historico'])===2);
$historical=bin2hex(random_bytes(16)); (new \Cogran\Repositories\UsuarioRepository($p))->rememberPassword(1,password_hash($historical,PASSWORD_DEFAULT),gmdate('Y-m-d H:i:s'));
$before=$snapshot($p); $rejected=false;
try {$s->executar(1,'admin-fixture',$historical,$historical,'REDEFINIR 1');} catch (DomainException $e) {$rejected=true;}
$check($rejected && $before===$snapshot($p));
foreach (['UPDATE usuario SET ativo=0 WHERE id=1','UPDATE cargo SET ativo=0 WHERE id=1'] as $sql) {
    [$db,$pw,$po]=memoriaM1(); $service=new RecuperacaoAdmin($db,$po); $db->exec($sql); $before=$snapshot($db); $rejected=false;
    try {$service->executar(1,'admin-fixture',$new,$new,'REDEFINIR 1');} catch (DomainException $e) {$rejected=true;}
    $check($rejected && $before===$snapshot($db));
}
echo 'Recuperação CLI: '.$checks.' verificações aprovadas; somente SQLite em memória.'.PHP_EOL;
