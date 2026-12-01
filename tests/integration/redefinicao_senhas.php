<?php
declare(strict_types=1);
// RF007: credenciais apenas sintéticas em SQLite na memória. Nunca usa MariaDB.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m1.php';
use Cogran\Services\{UsuarioService,AutenticacaoService,PoliticaSenha,ConflitoEdicaoException};
use Cogran\Repositories\UsuarioRepository;
use Cogran\Controllers\{UsuarioController,AuthController};

$checks=0;$failedLabel='';
$check=static function(bool $ok,string $label)use(&$checks,&$failedLabel):void{if(!$ok){$failedLabel=$label;throw new RuntimeException($label);}$checks++;};
$reject=static function(callable $fn,string $class,string $label)use($check):void{
    $caught=null;try{$fn();}catch(Throwable $e){$caught=$e;}$check($caught instanceof $class,$label);
};
$fixture=static function():array{
    [$pdo,$adminPassword,$policy]=memoriaM1();$old=bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO usuario(nome,login,email,matricula,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,?,?,2,1,0,?)')
        ->execute(['Alvo <ficticio>','reset-fixture','fixture@example.test','T007',password_hash($old,PASSWORD_DEFAULT),gmdate('Y-m-d H:i:s')]);
    return [$pdo,new UsuarioService($pdo,$policy),new AutenticacaoService($pdo,$policy),$policy,$adminPassword,$old];
};
$snapshot=static function(PDO $pdo):array{
    $out=[];foreach(['usuario','senha_historico','sessao','auditoria','cargo','permissao','cargo_permissao'] as $table)$out[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll();return $out;
};
$key=bin2hex(random_bytes(32));$bufferLevel=ob_get_level();ob_start();
try{
    [$pdo,$service,$auth,$policy,$adminPassword,$old]=$fixture();
    $adminToken=$auth->login('admin-fixture',$adminPassword);$a=$auth->login('reset-fixture',$old);$b=$auth->login('reset-fixture',$old);
    $closed=$auth->login('reset-fixture',$old);$auth->logout($closed);
    $before=$snapshot($pdo);$form=$service->resetForm(1,2,$key);
    $check(!array_key_exists('senha_hash',$form['target'])&&!array_key_exists('login',$form['target']),'Formulário recebe apenas identificação pública');
    $check($snapshot($pdo)===$before,'Consulta de confirmação não grava');
    $listing=$service->listing(1,[]);$check(!$listing['canReset'][1]&&$listing['canReset'][2],'Listagem permite outro alvo e oculta ação própria');
    $input=['_versao'=>$form['version'],'confirmar'=>'1'];$out=$service->resetPassword(1,2,$input,$key);
    $after=$snapshot($pdo);$row=$after['usuario'][1];$secret=$out['provisoria'];
    $check($out['id']===2&&PoliticaSenha::errors($secret,$policy)===[]&&strlen($secret)===32,'Provisória criptográfica segue AUT03');
    $check(password_verify($secret,$row['senha_hash'])&&password_get_info($row['senha_hash'])['algoName']!=='unknown','Hash adaptativo verificável');
    $check(!password_verify($old,$row['senha_hash'])&&(int)$row['troca_senha_obrigatoria']===1,'Senha antiga substituída e troca obrigatória');
    $preserved=$row;foreach(['senha_hash','troca_senha_obrigatoria'] as $k)$preserved[$k]=$before['usuario'][1][$k];
    $check($preserved===$before['usuario'][1],'Nome, login, contato, cargo, estado, motivo e bloqueios preservados');
    $check($after['usuario'][0]===$before['usuario'][0]&&array_slice($after,4)===array_slice($before,4),'Administrador e matriz de permissões preservados');
    $history=(new UsuarioRepository($pdo))->history(2,5);
    $check(count($history)===2&&password_verify($secret,$history[0])&&password_verify($old,$history[1]),'Histórico inclui anterior ausente e provisória');
    $check($auth->current($a)===null&&$auth->current($b)===null,'Duas sessões anteriores revogadas no servidor');
    $check($auth->current($closed)===null&&$auth->current($adminToken)->id===1,'Logout anterior e sessão do operador preservados');
    $sessions=$pdo->query('SELECT * FROM sessao WHERE usuario_id=2 ORDER BY id')->fetchAll();
    $check($sessions[0]['motivo_encerramento']==='SENHA_ALTERADA'&&$sessions[1]['motivo_encerramento']==='SENHA_ALTERADA','Revogações com motivo efetivo');
    $check($sessions[2]===$before['sessao'][3],'Sessão já encerrada não é reescrita');
    $audit=$pdo->query("SELECT * FROM auditoria WHERE acao='SENHA_REDEFINICAO_ADMIN'")->fetch();
    $meta=json_decode($audit['valores_posteriores'],true);
    $check((int)$audit['usuario_id']===1&&(int)$audit['entidade_id']===2&&$audit['entidade']==='usuario'&&$audit['resultado']==='SUCESSO','Auditoria identifica operador, alvo e resultado');
    $check($meta===['troca_senha_obrigatoria'=>1,'sessoes_revogadas'=>2,'motivo_encerramento'=>'SENHA_ALTERADA'],'Auditoria identifica revogação correspondente');
    $check($audit['data_hora_utc']===$sessions[0]['encerrada_em']&&$audit['valores_anteriores']===null,'Instante único e sem credencial anterior auditada');
    $check(strpos(json_encode($after),$secret)===false,'Texto puro ausente de todas as tabelas');
    foreach([$secret,$old,$row['senha_hash'],$before['usuario'][1]['senha_hash'],$form['version'],$a] as $s)$check(strpos(json_encode($audit),$s)===false,'Auditoria sem senha, hash ou token');
    $stable=$snapshot($pdo);$reject(static fn()=>$service->resetPassword(1,2,$input,$key),ConflitoEdicaoException::class,'Reenvio/segunda aba rejeitados');
    $check($snapshot($pdo)===$stable,'Reenvio não gera credencial, histórico ou auditoria adicionais');
    $check($auth->login('reset-fixture',$old)===null,'Senha antiga não autentica');
    $newToken=$auth->login('reset-fixture',$secret);$check(is_string($newToken)&&$auth->current($newToken)->trocaObrigatoria,'Provisória permite somente sessão com troca obrigatória');
    $_SESSION=['auth_token'=>$newToken,'csrf'=>$key];$authController=new AuthController('/cogran/public',$policy,$auth);
    $authController->dashboard();$check(http_response_code()===303,'Dashboard exige troca da provisória');
    $check(!$auth->changePassword($newToken,$secret,$old),'Troca própria rejeita a senha anterior pelo histórico');
    $finalPassword=bin2hex(random_bytes(16));$check($auth->changePassword($newToken,$secret,$finalPassword),'Troca própria por nova senha continua funcional');
    $check($auth->current($newToken)===null&&$auth->login('reset-fixture',$secret)===null,'Troca revoga sessão provisória e invalida a provisória');
    $finalToken=$auth->login('reset-fixture',$finalPassword);$check(!$auth->current($finalToken)->trocaObrigatoria,'Nova autenticação libera fluxo normal');
    $check($auth->current($a)===null&&$auth->current($b)===null,'Novo login não restaura sessões antigas');
    $check($auth->current($adminToken)->id===1,'Operador permanece autenticado após ciclo completo');

    // Revalidação do operador, escopos, alvo e dados forjados em memória separada.
    [$p,$s,$au,$po,$ap,$op]=$fixture();$v=$s->resetForm(1,2,$key)['version'];$valid=['_versao'=>$v,'confirmar'=>'1'];
    $reject(static fn()=>$s->resetForm(1,1,$key),DomainException::class,'Própria conta usa troca autenticada');
    $reject(static fn()=>$s->resetForm(1,999,$key),OutOfBoundsException::class,'Conta inexistente');
    $reject(static fn()=>$s->resetPassword(1,999,$valid,$key),OutOfBoundsException::class,'POST inexistente');
    foreach([['_versao'=>[],'confirmar'=>'1'],['_versao'=>'forjada','confirmar'=>'1'],['_versao'=>$v,'confirmar'=>'1']] as $i=>$bad){
        $stable=$snapshot($p);$reject(static fn()=>$s->resetPassword(1,2,$bad,$i===2?'outra-sessao':$key),ConflitoEdicaoException::class,'Versão inválida ou sessão diferente');$check($snapshot($p)===$stable,'Conflito sem escrita');
    }
    foreach([['_versao'=>$v],$valid+['cargo_id'=>'1'],$valid+['senha_hash'=>'forjado'],array_replace($valid,['confirmar'=>[]])] as $bad){
        $stable=$snapshot($p);$reject(static fn()=>$s->resetPassword(1,2,$bad,$key),InvalidArgumentException::class,'Confirmação e lista de campos');$check($snapshot($p)===$stable,'Entrada inválida sem gravação parcial');
    }
    $reject(static fn()=>$s->resetPassword(2,1,$valid,$key),DomainException::class,'Sem gerenciar_usuarios');
    $p->exec("INSERT INTO cargo_permissao VALUES(2,2,'REDUZIDO')");
    $reject(static fn()=>$s->resetForm(2,1,$key),DomainException::class,'Permissão de escopo reduzido negada');
    $p->exec('UPDATE cargo_permissao SET escopo=NULL WHERE cargo_id=2 AND permissao_id=2');
    $reject(static fn()=>$s->resetForm(2,1,$key),DomainException::class,'Gestor não redefine alvo com privilégios superiores');
    foreach(['ativo=0','troca_senha_obrigatoria=1',"bloqueado_ate='2099-01-01 00:00:00'"] as $change){
        $p->exec('UPDATE usuario SET '.$change.' WHERE id=1');$reject(static fn()=>$s->resetPassword(1,2,$valid,$key),DomainException::class,'Operador revalidado no POST');
        $p->exec('UPDATE usuario SET ativo=1,troca_senha_obrigatoria=0,bloqueado_ate=NULL WHERE id=1');
    }
    $p->exec('UPDATE cargo SET ativo=0 WHERE id=1');$reject(static fn()=>$s->resetPassword(1,2,$valid,$key),DomainException::class,'Cargo do operador inativo');$p->exec('UPDATE cargo SET ativo=1 WHERE id=1');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=2');$reject(static fn()=>$s->resetPassword(1,2,$valid,$key),DomainException::class,'Permissão removida depois da abertura');

    // Erros em cada etapa crítica devem reverter inclusive histórico e sessões.
    foreach(['INSERT INTO senha_historico','UPDATE usuario SET senha_hash','UPDATE sessao','INSERT INTO auditoria'] as $failure){
        [$p,$s,$au,$po,$ap,$op]=$fixture();$au->login('reset-fixture',$op);$v=$s->resetForm(1,2,$key)['version'];$stable=$snapshot($p);$p->falharSql=$failure;
        $reject(static fn()=>$s->resetPassword(1,2,['_versao'=>$v,'confirmar'=>'1'],$key),PDOException::class,'Falha de persistência propagada sem confirmação');
        $p->falharSql=null;$check(!$p->inTransaction()&&$snapshot($p)===$stable,'Rollback de credencial, flag, histórico, sessões e auditoria');
    }
    // O gerador atual suporta políticas longas; 60 caracteres não são impossíveis.
    [$p,$s,$au,$po,$ap,$op]=$fixture();$po['senha_minima']=60;$longPolicy=new UsuarioService($p,$po);
    $v=$longPolicy->resetForm(1,2,$key)['version'];$longReset=$longPolicy->resetPassword(1,2,['_versao'=>$v,'confirmar'=>'1'],$key);
    $check(strlen($longReset['provisoria'])>=60&&strlen($longReset['provisoria'])<=72&&PoliticaSenha::errors($longReset['provisoria'],$po)===[],'Política longa suportada sem ultrapassar o limite bcrypt');
    // 73 excede os 72 bytes de bcrypt: preservar a prova de falha sem escrita.
    [$p,$s,$au,$po,$ap,$op]=$fixture();$v=$s->resetForm(1,2,$key)['version'];$stable=$snapshot($p);$po['senha_minima']=73;$impossible=new UsuarioService($p,$po);
    $reject(static fn()=>$impossible->resetPassword(1,2,['_versao'=>$v,'confirmar'=>'1'],$key),RuntimeException::class,'Política incompatível falha com segurança');$check($snapshot($p)===$stable,'Falha de geração não grava');
    $p->falharConexao=true;$reject(static fn()=>$s->resetForm(1,2,$key),PDOException::class,'Conexão indisponível');$p->falharConexao=false;

    // RF005: redefinição não ativa conta nem remove bloqueio vigente.
    $p->exec("UPDATE usuario SET ativo=0,tentativas_falhas=5,bloqueado_ate='2099-01-01 00:00:00',motivo_desativacao='Motivo ficticio' WHERE id=2");
    $v=$s->resetForm(1,2,$key)['version'];$reset=$s->resetPassword(1,2,['_versao'=>$v,'confirmar'=>'1'],$key);$r=$p->query('SELECT * FROM usuario WHERE id=2')->fetch();
    $check((int)$r['ativo']===0&&(int)$r['tentativas_falhas']===5&&$r['bloqueado_ate']==='2099-01-01 00:00:00'&&$r['motivo_desativacao']==='Motivo ficticio','Reset preserva inatividade, bloqueio e motivo');
    $check($au->login('reset-fixture',$reset['provisoria'])===null,'Inativo continua sem autenticar');
    $v=$s->stateForm(1,2,$key)['version'];$s->changeState(1,2,['_versao'=>$v,'acao'=>'reativar','confirmar'=>'1'],$key);
    $check($au->login('reset-fixture',$reset['provisoria'])===null,'Reativação preserva bloqueio de autenticação');
    $p->exec('UPDATE usuario SET tentativas_falhas=0,bloqueado_ate=NULL WHERE id=2');$check($au->current($au->login('reset-fixture',$reset['provisoria']))->trocaObrigatoria,'Conta desbloqueada em fixture continua exigindo troca');
    $created=$s->create(1,['nome'=>'Criado ficticio','login'=>'criado-fixture','cargo_id'=>'2']);$v=$s->resetForm(1,$created['id'],$key)['version'];$reset=$s->resetPassword(1,$created['id'],['_versao'=>$v,'confirmar'=>'1'],$key);
    $check($au->login('criado-fixture',$created['provisoria'])===null&&is_string($au->login('criado-fixture',$reset['provisoria'])),'RF003: senha inicial substituída com segurança');
    $p->exec('UPDATE usuario SET cargo_id=3 WHERE id=2');$v=$s->resetForm(1,2,$key)['version'];
    $reset=$s->resetPassword(1,2,['_versao'=>$v,'confirmar'=>'1'],$key);
    $check((int)$p->query('SELECT ativo FROM cargo WHERE id=3')->fetchColumn()===0&&$au->login('reset-fixture',$reset['provisoria'])===null,'Reset não reativa cargo inativo nem libera autenticação');

    // Histórico com muitas duplicatas não pode reduzir as cinco entradas distintas.
    [$p,$s,$au,$po,$ap,$op]=$fixture();$repo=new UsuarioRepository($p);$candidates=[];
    for($i=0;$i<5;$i++){$candidates[]=bin2hex(random_bytes(16));$repo->rememberPassword(2,password_hash($candidates[$i],PASSWORD_DEFAULT),'2026-01-01 00:00:00');}
    $last=$repo->history(2,1)[0];for($i=0;$i<8;$i++)$repo->rememberPassword(2,$last,'2026-01-02 00:00:00');
    $history=$repo->history(2,5);$check(count($history)===5&&password_verify($candidates[0],$history[4]),'Deduplicação anterior ao limite de cinco');
    $sequence=[$candidates[0],$candidates[4],bin2hex(random_bytes(16))];$generated=PoliticaSenha::temporary($po,$history,static function()use(&$sequence):string{return array_shift($sequence);});
    $check(!in_array($generated,$candidates,true)&&$sequence===[],'Gerador rejeita candidatas proibidas do histórico');
    $reject(static fn()=>PoliticaSenha::temporary($po,$history,static fn()=>$candidates[0]),RuntimeException::class,'Colisão repetida não entrega senha reutilizada');
    $p->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute([$last]);$token=$au->login('reset-fixture',$candidates[4]);
    $check(!$au->changePassword($token,$candidates[4],$candidates[0]),'Troca própria também protege quinta senha com duplicatas');

    // Controller real, sessão e resposta em memória, sem gravar HTML/provisória.
    [$p,$s,$au,$po,$ap,$op]=$fixture();$_SESSION=['auth_token'=>$au->login('admin-fixture',$ap),'csrf'=>$key];$_GET=['id'=>'2'];
    $controller=new UsuarioController('/cogran/public',$po,$au,$s);$stable=$snapshot($p);
    ob_start();$controller->resetForm();$html=ob_get_clean();
    $check(strpos($html,'Alvo &lt;ficticio&gt;')!==false&&strpos($html,'todas as sessões')!==false,'Confirmação acessível com escape e aviso de revogação');
    $check(strpos($html,'data-secret-value')===false&&strpos($html,'senha_hash')===false,'GET não entrega credenciais');
    $check($p->query('SELECT * FROM usuario ORDER BY id')->fetchAll()===$stable['usuario'],'GET preserva contas');
    $v=$s->resetForm(1,2,$key)['version'];$_POST=['_csrf'=>'invalido','_versao'=>$v,'confirmar'=>'1'];
    ob_start();$controller->resetPassword();$html=ob_get_clean();$check(http_response_code()===403&&strpos($html,'data-secret-value')===false,'CSRF inválido sem provisória');
    $_POST=['_csrf'=>$key,'_versao'=>$v];ob_start();$controller->resetPassword();$html=ob_get_clean();$check(http_response_code()===422&&strpos($html,'role="alert"')!==false,'Confirmação obrigatória com 422');
    $_POST=['_csrf'=>$key,'_versao'=>$v,'confirmar'=>'1'];$sessionBefore=$_SESSION;
    ob_start();$controller->resetPassword();$html=ob_get_clean();
    $check(http_response_code()===200&&strpos($html,'data-one-time-secret')!==false,'Sucesso entrega resultado único');
    preg_match('/id="senha-provisoria"[^>]*value="([a-f0-9]{32})"/',$html,$match);$check(isset($match[1]),'Credencial exibida somente no campo protegido');
    $check($_SESSION===$sessionBefore&&strpos(json_encode($_SESSION),$match[1])===false&&strpos(json_encode($_GET),$match[1])===false,'Sem provisória em sessão PHP ou URL');
    $check(strpos($html,'type="password" readonly')!==false&&strpos($html,'no GitHub')!==false,'Campo mascarado e aviso de entrega segura');
    ob_start();$controller->resetPassword();$replay=ob_get_clean();$check(http_response_code()===409&&strpos($replay,$match[1])===false&&strpos($replay,'data-secret-value')===false,'Refresh POST não reexibe nem redefine');
    ob_start();$controller->resetForm();$again=ob_get_clean();$check(strpos($again,$match[1])===false&&strpos($again,'data-secret-value')===false,'GET posterior não recupera provisória');
    $_GET=['id'=>'0'];ob_start();$controller->resetForm();ob_end_clean();$check(http_response_code()===400,'ID inválido 400');
    $_GET=['id'=>'999'];ob_start();$controller->resetForm();ob_end_clean();$check(http_response_code()===404,'ID ausente 404');
    $_GET=['id'=>'1'];ob_start();$controller->resetForm();ob_end_clean();$check(http_response_code()===403,'Reset próprio negado na interface');
    $_SESSION=[];ob_start();$controller->resetForm();ob_end_clean();$check(http_response_code()===303,'Sessão ausente exige autenticação');
    while(ob_get_level()>$bufferLevel)ob_end_clean();
    echo "RF007 isolado: $checks verificações aprovadas; sem escrita MariaDB.\n";
}catch(Throwable $e){
    while(ob_get_level()>$bufferLevel)ob_end_clean();
    // Só rótulo do teste/linha; nunca argumentos, HTML ou credenciais.
    fwrite(STDERR,'RF007 isolado: falha ('.get_class($e).', linha '.$e->getLine().'): '.$failedLabel."\n");exit(1);
}
