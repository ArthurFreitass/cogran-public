<?php
declare(strict_types=1);
require dirname(__DIR__).'/support/memoria_m1.php';
use Cogran\Services\{CargoService,UsuarioService,AutenticacaoService,ConflitoEdicaoException};
use Cogran\Controllers\CargoPermissaoController;
[$pdo,$password,$policy]=memoriaM1();
// Somente este fixture SQLite; nenhum schema real é executado.
$pdo->exec('ALTER TABLE cargo ADD COLUMN descricao TEXT; ALTER TABLE permissao ADD COLUMN descricao TEXT;');
$pdo->exec("UPDATE permissao SET descricao=codigo; INSERT INTO permissao VALUES(4,'solicitar_ajuste','Solicitar'),(5,'aprovar_ajuste','Aprovar'),(6,'consultar_trilha_auditoria','Auditoria'),(7,'consultar_historico_movimentacoes','Historico'); INSERT INTO cargo_permissao SELECT 1,id,NULL FROM permissao WHERE id>3;");
$s=new CargoService($pdo,$policy);$auth=new AutenticacaoService($pdo,$policy);$users=new UsuarioService($pdo,$policy);$key='chave-ficticia-rf006';$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$reject=static function(callable $fn,string $type,string $label)use($check):void{try{$fn();throw new RuntimeException('Aceita indevidamente');}catch(Throwable $e){$check($e instanceof $type,$label);}};
$snapshot=static function()use($pdo):array{$a=[];foreach(['cargo','cargo_permissao','usuario','sessao','senha_historico','auditoria'] as $t)$a[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY '.($t==='cargo_permissao'?'cargo_id,permissao_id':'id'))->fetchAll();return $a;};
$payload=static function(?int $id,string $mode,array $changes=[])use($s,$key):array{$f=$s->form(1,$id,$mode,$key);$p=[];foreach($f['catalog'] as $c)if(array_key_exists($c['codigo'],$f['values']['permissoes']))$p[(string)$c['id']]=$f['values']['permissoes'][$c['codigo']]??'IRRESTRITO';return array_replace(['_versao'=>$f['version'],'confirmar'=>'1','nome'=>$f['values']['nome'],'descricao'=>$f['values']['descricao']??'','ativo'=>(string)$f['values']['ativo'],'permissoes'=>$p],$changes);};
ob_start();
$check($s->listing(1,[])['total']===3,'Listagem autorizada');
$before=$snapshot();$s->form(1,null,'novo',$key);$check($before===$snapshot(),'Formulário GET não grava configuração');
$input=$payload(null,'novo',['nome'=>'Cargo ficticio','descricao'=>'Descricao ficticia','permissoes'=>['1'=>'REDUZIDO']]);
$created=$s->save(1,null,'novo',$input,$key);$id=$created['id'];
$f=$s->form(1,$id,'editar',$key);$check($f['values']['nome']==='Cargo ficticio'&&$f['values']['permissoes']===['visualizar_dashboard'=>'REDUZIDO'],'Criação válida com escopo');
$event=$pdo->query('SELECT * FROM auditoria ORDER BY id DESC LIMIT 1')->fetch();
$check($event['acao']==='CARGO_CRIADO'&&(int)$event['usuario_id']===1&&$event['entidade']==='cargo'&&(int)$event['entidade_id']===$id,'Auditoria de criação identifica operador/alvo');
$check(json_decode($event['valores_anteriores'],true)===[]&&json_decode($event['valores_posteriores'],true)['permissoes']===['visualizar_dashboard'=>'REDUZIDO'],'Snapshot de configuração auditado');
$reject(static fn()=>$s->save(1,null,'novo',$payload(null,'novo',['nome'=>'Cargo ficticio']),$key),InvalidArgumentException::class,'Nome duplicado');
foreach([['nome'=>''],['nome'=>str_repeat('x',61)],['descricao'=>[]],['ativo'=>'2'],['permissoes'=>['999'=>'IRRESTRITO']],['permissoes'=>['2'=>'CONSUMO']],['permissoes'=>['1'=>[]]],['confirmar'=>'0'],['usuario_id'=>'1']] as $bad){$before=$snapshot();$reject(static fn()=>$s->save(1,$id,'editar',$payload($id,'editar',$bad),$key),InvalidArgumentException::class,'Dados inválidos recusados');$check($before===$snapshot(),'Inválido preserva configuração e auditoria');}
$reject(static fn()=>$s->form(1,999,'editar',$key),OutOfBoundsException::class,'Cargo inexistente');
$stale=$payload($id,'editar');$s->save(1,$id,'editar',$payload($id,'editar',['nome'=>'Nome novo','permissoes'=>['1'=>'CONSUMO']]),$key);
$before=$snapshot();$reject(static fn()=>$s->save(1,$id,'editar',$stale,$key),ConflitoEdicaoException::class,'Segunda aba conflita');$check($before===$snapshot(),'Conflito não deixa sobrescrita/parcial');
$reject(static fn()=>$s->save(1,$id,'editar',$payload($id,'editar'),'outra-chave'),ConflitoEdicaoException::class,'Versão vinculada à sessão');
$before=$snapshot();$noop=$s->save(1,$id,'editar',$payload($id,'editar'),$key);$check(!$noop['changed']&&$before===$snapshot(),'Sem mudanças não duplica evento');
$source=$s->form(1,$id,'editar',$key)['values'];$clone=$s->save(1,$id,'clonar',$payload($id,'clonar',['nome'=>'Clone ficticio']),$key)['id'];
$check($s->form(1,$clone,'editar',$key)['values']['permissoes']===$source['permissoes'],'Clone copia escopos');
$check($s->form(1,$id,'editar',$key)['values']===$source&&(int)$pdo->query('SELECT COUNT(*) FROM usuario WHERE cargo_id='.$clone)->fetchColumn()===0,'Origem preservada e usuários não copiados');
$event=$pdo->query('SELECT * FROM auditoria ORDER BY id DESC LIMIT 1')->fetch();$check($event['acao']==='CARGO_CLONADO'&&json_decode($event['valores_posteriores'],true)['origem_cargo_id']===$id,'Clone rastreia origem');
$warning=$s->save(1,$clone,'editar',$payload($clone,'editar',['permissoes'=>['4'=>'IRRESTRITO','5'=>'IRRESTRITO']]),$key);$check($warning['warning'],'RN025 gera aviso sem bloquear');
$s->save(1,$clone,'inativar',['_versao'=>$s->form(1,$clone,'inativar',$key)['version'],'confirmar'=>'1'],$key);$check((int)$s->form(1,$clone,'editar',$key)['values']['ativo']===0,'Inativação sem usuários ativos');
$s->save(1,$clone,'editar',$payload($clone,'editar',['ativo'=>'1']),$key);$check((int)$s->form(1,$clone,'editar',$key)['values']['ativo']===1,'Reativação do cargo');
foreach([['nome'=>'Outro Admin'],['ativo'=>'0'],['permissoes'=>['3'=>'IRRESTRITO']],['permissoes'=>['2'=>'IRRESTRITO']]] as $bad)$reject(static fn()=>$s->save(1,1,'editar',$payload(1,'editar',$bad),$key),DomainException::class,'Admin preserva identificação/gestão/estado');
$reject(static fn()=>$s->form(1,1,'inativar',$key),DomainException::class,'Admin não pode ser inativado');
$pdo->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,?,1,0,?)')->execute(['Pessoa alvo','alvo-cargo-fixture',password_hash($password,PASSWORD_DEFAULT),$id,'2026-01-01']);$target=(int)$pdo->lastInsertId();
$targetToken=$auth->login('alvo-cargo-fixture',$password);$check(is_string($targetToken),'Sessão existente do usuário');
$reject(static fn()=>$s->form(1,$id,'inativar',$key),DomainException::class,'Usuários ativos exigem reatribuição prévia');
$reject(static fn()=>$s->save(1,$id,'editar',$payload($id,'editar',['ativo'=>'0']),$key),DomainException::class,'Não contorna inativação pelo formulário editar');
$reject(static fn()=>$s->listing($target,[]),DomainException::class,'Usuário sem permissão não lista');
$s->save(1,$id,'editar',$payload($id,'editar',['permissoes'=>['1'=>'IRRESTRITO','2'=>'IRRESTRITO']]),$key);
$check($auth->permissions($target)['gerenciar_usuarios']===null&&$auth->status($targetToken)!==null,'Concessão na próxima requisição preserva sessão');
$uc=new \Cogran\Controllers\UsuarioController('/cogran/public',$policy,$auth,$users);$_SESSION=['auth_token'=>$targetToken,'csrf'=>$key];$_GET=[];http_response_code(200);ob_start();$uc->index();ob_end_clean();$check(http_response_code()===200,'Endpoint concedido funciona na requisição seguinte');
$s->save(1,$id,'editar',$payload($id,'editar',['permissoes'=>['1'=>'REDUZIDO']]),$key);
$check(!array_key_exists('gerenciar_usuarios',$auth->permissions($target))&&$auth->permissions($target)['visualizar_dashboard']==='REDUZIDO','Remoção e escopo atualizados sem cache');
ob_start();$uc->index();ob_end_clean();$check(http_response_code()===403&&$auth->status($targetToken)!==null,'Endpoint revogado nega acesso mantendo sessão válida');
$reject(static fn()=>$s->listing($target,[]),DomainException::class,'Revogação aplicada na ação seguinte');
$pdo->prepare('UPDATE usuario SET ativo=0 WHERE id=?')->execute([$target]);
$s->save(1,$id,'inativar',['_versao'=>$s->form(1,$id,'inativar',$key)['version'],'confirmar'=>'1'],$key);
$check((int)$pdo->query('SELECT COUNT(*) FROM usuario WHERE cargo_id='.$id)->fetchColumn()===1,'Inativação preserva vínculo histórico');
$react=$users->stateForm(1,$target,$key);$reject(static fn()=>$users->changeState(1,$target,['_versao'=>$react['version'],'acao'=>'reativar','confirmar'=>'1'],$key),DomainException::class,'AUT08 impede RF005 reativar com cargo inativo');
// Simula estado legado inconsistente para testar defesa no login/inspeção, sem base real.
$pdo->prepare('UPDATE usuario SET ativo=1 WHERE id=?')->execute([$target]);
$check($auth->status($targetToken)===null&&$auth->login('alvo-cargo-fixture',$password)===null,'Cargo inativo recusa sessão existente e novo login');
$pdo->prepare('UPDATE usuario SET ativo=0 WHERE id=?')->execute([$target]);
// Delegado fictício não pode conceder o que não possui nem retirar sua própria gestão.
$delegateRole=$s->save(1,null,'novo',$payload(null,'novo',['nome'=>'Delegado ficticio','permissoes'=>['3'=>'IRRESTRITO']]),$key)['id'];
$pdo->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,?,1,0,?)')->execute(['Delegado','delegado-fixture',password_hash($password,PASSWORD_DEFAULT),$delegateRole,'2026-01-01']);$delegate=(int)$pdo->lastInsertId();
$f=$s->form($delegate,null,'novo',$key);$reject(static fn()=>$s->save($delegate,null,'novo',['_versao'=>$f['version'],'nome'=>'Elevar','ativo'=>'1','confirmar'=>'1','permissoes'=>['2'=>'IRRESTRITO']],$key),DomainException::class,'Concessão superior negada');
$reject(static fn()=>$s->form($delegate,1,'editar',$key),DomainException::class,'Alvo mais privilegiado negado');
$f=$s->form($delegate,$delegateRole,'editar',$key);$reject(static fn()=>$s->save($delegate,$delegateRole,'editar',['_versao'=>$f['version'],'nome'=>'Delegado ficticio','ativo'=>'1','confirmar'=>'1','permissoes'=>[]],$key),DomainException::class,'Auto remoção administrativa negada');
$pdo->prepare("UPDATE cargo_permissao SET escopo='PARAMETROS' WHERE cargo_id=?")->execute([$delegateRole]);$reject(static fn()=>$s->listing($delegate,[]),DomainException::class,'Gestão exige escopo irrestrito');$pdo->prepare('UPDATE cargo_permissao SET escopo=NULL WHERE cargo_id=?')->execute([$delegateRole]);
foreach(['INSERT INTO auditoria','INSERT INTO cargo_permissao'] as $failure){$input=$payload($clone,'editar',['nome'=>'Não persistir','permissoes'=>['1'=>'IRRESTRITO']]);$before=$snapshot();$pdo->falharSql=$failure;$reject(static fn()=>$s->save(1,$clone,'editar',$input,$key),PDOException::class,'Falha transacional propagada');$pdo->falharSql=null;$check($before===$snapshot(),'Rollback de cargo/vínculos/auditoria');}
foreach(['novo','clonar','inativar'] as $mode){$source=$mode==='novo'?null:$clone;$input=$mode==='inativar'?['_versao'=>$s->form(1,$clone,$mode,$key)['version'],'confirmar'=>'1']:$payload($source,$mode,['nome'=>'Não criar '.$mode]);$before=$snapshot();$pdo->falharSql='INSERT INTO auditoria';$reject(static fn()=>$s->save(1,$source,$mode,$input,$key),PDOException::class,'Auditoria obrigatória em cada operação');$pdo->falharSql=null;$check($before===$snapshot(),'Rollback de criação/clonagem/inativação');}
$controller=new CargoPermissaoController('/cogran/public',$policy,$auth,$s);$token=$auth->login('admin-fixture',$password);$_SESSION=['auth_token'=>$token,'csrf'=>$key];$_GET=[];http_response_code(200);
ob_start();$controller->index();$html=ob_get_clean();$check(strpos($html,'Gestão de cargos')!==false&&strpos($html,'Clonar')!==false,'Listagem integrada');
foreach([[],['_csrf'=>'errado']] as $bad){$_POST=$bad;ob_start();$controller->create();ob_end_clean();$check(http_response_code()===403,'CSRF em POST');}
$_POST=['_csrf'=>$key]+$payload(null,'novo',['nome'=>'']);ob_start();$controller->create();$html=ob_get_clean();$check(http_response_code()===422&&strpos($html,'role="alert"')!==false,'Validação acessível');
$_POST=['_csrf'=>$key]+$payload(null,'novo',['nome'=>'Via HTTP <teste>']);ob_start();$controller->create();ob_end_clean();$check(http_response_code()===303&&isset($_SESSION['cargo_notice']),'Sucesso usa PRG e flash');
$_GET=[];ob_start();$controller->index();$html=ob_get_clean();$check(strpos($html,'Via HTTP &lt;teste&gt;')!==false&&!isset($_SESSION['cargo_notice']),'Escape e flash único');
$_GET=['id'=>(string)$clone];$_POST=['_csrf'=>$key]+$payload($clone,'editar',['nome'=>'Primeira aba']);ob_start();$controller->update();ob_end_clean();ob_start();$controller->update();$html=ob_get_clean();$check(http_response_code()===409&&strpos($html,'Reabrir')!==false,'HTTP 409 recuperável');
$_GET=['id'=>'999'];ob_start();$controller->editForm();ob_end_clean();$check(http_response_code()===404,'Controller inexistente');
$_SESSION=[];ob_start();$controller->index();ob_end_clean();$check(http_response_code()===303,'Rotas exigem autenticação');
$audit=json_encode($pdo->query("SELECT * FROM auditoria WHERE entidade='cargo'")->fetchAll());$check(strpos($audit,$password)===false&&strpos($audit,$token)===false&&strpos($audit,'senha_hash')===false,'Auditoria sem segredos');
if(!defined('COGRAN_ROOT'))define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new \Cogran\Core\Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
$property=new ReflectionProperty(\Cogran\Core\Router::class,'routes');$property->setAccessible(true);$map=$property->getValue($router);
foreach(['GET /cargos'=>'index','GET /cargos/novo'=>'newForm','POST /cargos/novo'=>'create','GET /cargos/editar'=>'editForm','POST /cargos/editar'=>'update','GET /cargos/clonar'=>'cloneForm','POST /cargos/clonar'=>'cloneRole','GET /cargos/inativar'=>'deactivateForm','POST /cargos/inativar'=>'deactivate'] as $route=>$method)$check(isset($map[$route])&&$map[$route][0] instanceof CargoPermissaoController&&$map[$route][1]===$method,'Mapa real de rotas RF006');
ob_end_clean();echo "RF006 isolado: $checks verificações aprovadas; sem MariaDB.\n";
