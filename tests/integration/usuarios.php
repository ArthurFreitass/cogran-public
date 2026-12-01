<?php
declare(strict_types=1);
require dirname(__DIR__).'/support/memoria_m1.php';
use Cogran\Services\{UsuarioService,AutenticacaoService,PoliticaSenha};
use Cogran\Controllers\UsuarioController;
use Cogran\Core\{Router,ErrorHandler};

[$pdo,$password,$policy]=memoriaM1();$service=new UsuarioService($pdo,$policy);$auth=new AutenticacaoService($pdo,$policy);
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$counts=static function()use($pdo):array{return array_map(static function(string $t)use($pdo):int{return (int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn();},['usuario','senha_historico','auditoria']);};
$reject=static function(callable $fn,string $class,string $label)use($check):void{try{$fn();throw new RuntimeException($label);}catch(Throwable $e){$check($e instanceof $class,$label);}};
$input=['nome'=>'Pessoa fictícia <script>alert(1)</script>','login'=>'nova-fixture','email'=>'pessoa@example.test','matricula'=>'F001','cargo_id'=>'2'];
ob_start();
$out=$service->create(1,$input);$id=$out['id'];
$row=$pdo->query('SELECT * FROM usuario WHERE id='.(int)$id)->fetch();
$check(password_verify($out['provisoria'],$row['senha_hash']) && $row['senha_hash']!==$out['provisoria'],'Hash da senha gerada');
$check(PoliticaSenha::errors($out['provisoria'],$policy)===[],'Senha gerada segue AUT03');
$check((int)$row['ativo']===1 && (int)$row['troca_senha_obrigatoria']===1 && (int)$row['tentativas_falhas']===0,'Estado inicial definido no servidor');
$check((int)$row['cargo_id']===2 && $row['email']===$input['email'] && $row['matricula']===$input['matricula'],'Campos do modelo');
$check((int)$pdo->query('SELECT COUNT(*) FROM senha_historico WHERE usuario_id='.(int)$id)->fetchColumn()===1,'Histórico inicial');
$audit=$pdo->query("SELECT * FROM auditoria WHERE acao='USUARIO_CRIADO' ORDER BY id DESC LIMIT 1")->fetch();
$check((int)$audit['usuario_id']===1 && (int)$audit['entidade_id']===$id && $audit['resultado']==='SUCESSO','Autor e alvo auditados');
$serialized=json_encode($audit);
$check(strpos($serialized,$out['provisoria'])===false && strpos($serialized,$row['senha_hash'])===false && strpos($serialized,$input['email'])===false,'Auditoria minimizada e sem credenciais');
$loginToken=$auth->login($input['login'],$out['provisoria']);
$check($auth->current($loginToken)->trocaObrigatoria,'Conta criada exige troca no login');
$result=$service->listing(1,[]);
$check($result['total']===2 && count($result['items'])===2,'Listagem autorizada');
$check(!array_key_exists('senha_hash',$result['items'][0])&&!array_key_exists('email',$result['items'][0]),'Listagem não retorna segredo ou contato desnecessário');
$check($service->listing(1,['q'=>'nova-fixture'])['total']===1,'Busca por login');
$check($service->listing(1,['q'=>"' OR 1=1 --"])['total']===0,'Busca parametrizada');
$check($service->listing(1,['q'=>'%'])['total']===0,'Wildcard pesquisado literalmente');
$check($service->listing(1,['cargo_id'=>'2','ativo'=>'1'])['total']===1,'Filtros previstos');
foreach([
    $input, array_replace($input,['login'=>'NOVA-FIXTURE']),
    array_replace($input,['login'=>'obrigatorio','nome'=>'']),array_replace($input,['login'=>'']),
    array_replace($input,['login'=>'tipo','nome'=>[]]),array_replace($input,['login'=>'comprido','nome'=>str_repeat('x',121)]),
    array_replace($input,['login'=>'invalido-email','email'=>'sem-arroba']),array_replace($input,['login'=>'invalido-cargo','cargo_id'=>'999']),
    array_replace($input,['login'=>'inativo-cargo','cargo_id'=>'3']),array_replace($input,['login'=>'flag-forjada','ativo'=>'0']),
    array_replace($input,['login'=>'senha-forjada','senha_hash'=>'forjado']),array_replace($input,['login'=>'cargo-array','cargo_id'=>[]])
] as $bad){$before=$counts();$reject(static fn()=>$service->create(1,$bad),InvalidArgumentException::class,'Entrada inválida/duplicada não aceita');$check($before===$counts(),'Validação não persiste parcialmente');}
$reject(static fn()=>$service->listing(1,['ativo'=>'x']),InvalidArgumentException::class,'Filtro inválido');
$reject(static fn()=>$service->listing(1,['pagina'=>'0']),InvalidArgumentException::class,'Página inválida');
for($i=0;$i<23;$i++)$pdo->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,2,1,1,?)')->execute(['Fixture '.$i,'pagina-'.$i,password_hash(bin2hex(random_bytes(12)),PASSWORD_DEFAULT),'2033-01-01 00:00:00']);
$check(count($service->listing(1,['pagina'=>'1'])['items'])===20 && count($service->listing(1,['pagina'=>'2'])['items'])===5,'Paginação 20 por página');
$check($service->listing(1,['pagina'=>'999'])['page']===2,'Página fora da faixa limitada');
$zero=$service->create(1,array_replace($input,['login'=>'zero-fixture','email'=>'','matricula'=>'0']));
$zeroRow=$pdo->query('SELECT matricula,email FROM usuario WHERE id='.(int)$zero['id'])->fetch();
$check($zeroRow['matricula']==='0' && $zeroRow['email']===null,'Matrícula textual zero preservada e opcional vazio vira NULL');
$pdo->exec("INSERT INTO cargo VALUES(4,'Delegado ficticio',1); INSERT INTO cargo_permissao VALUES(4,2,NULL)");
$pdo->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,4,1,0,?)')->execute(['Delegado ficticio','delegado-fixture',password_hash($password,PASSWORD_DEFAULT),'2033-01-01 00:00:00']);$delegated=(int)$pdo->lastInsertId();
$allowed=$service->form($delegated)['roles'];
$check(count($allowed)===1 && (int)$allowed[0]['id']===4,'Cargos oferecidos limitados aos privilégios do ator');
$reject(static fn()=>$service->create($delegated,array_replace($input,['login'=>'elevar','cargo_id'=>'1'])),DomainException::class,'Elevação recusada no servidor');
$reject(static fn()=>$service->listing($id,[]),DomainException::class,'Sem gerenciar_usuarios não lista');
$pdo->exec("UPDATE cargo_permissao SET escopo='REDUZIDO' WHERE cargo_id=4");
$reject(static fn()=>$service->listing($delegated,[]),DomainException::class,'Escopo restrito não amplia gestão');
$pdo->exec('UPDATE usuario SET ativo=0 WHERE id=1');$reject(static fn()=>$service->listing(1,[]),DomainException::class,'Ator inativo recusado');$pdo->exec('UPDATE usuario SET ativo=1 WHERE id=1');
$token=$auth->login('admin-fixture',$password);$controller=new UsuarioController('/cogran/public',$policy,$auth,$service);
$_SESSION=['auth_token'=>$token,'csrf'=>'csrf-fixture'];$_GET=['q'=>'nova-fixture'];http_response_code(200);
ob_start();$controller->index();$html=ob_get_clean();
$check(strpos($html,'<script>alert(1)</script>')===false && strpos($html,'&lt;script&gt;')!==false,'Listagem escapa HTML');
$check(strpos($html,'/usuarios/novo')!==false && strpos($html,'name="cargo_id"')!==false,'Listagem integrada e filtrável');
ob_start();$controller->newForm();$form=ob_get_clean();
$check(strpos($form,'name="_csrf"')!==false && strpos($form,'name="senha_hash"')===false && strpos($form,'name="ativo"')===false,'Formulário não confia em flags');
$_POST=['_csrf'=>'errado']+$input;$before=$counts();
ob_start();$controller->create();ob_end_clean();
$check(http_response_code()===403 && $counts()[0]===$before[0],'CSRF inválido não cadastra');
$_POST=['_csrf'=>'csrf-fixture']+array_replace($input,['login'=>'via-controller']);http_response_code(200);
ob_start();$controller->create();$body=ob_get_clean();
$check(http_response_code()===201 && strpos($body,'id="senha-provisoria"')!==false,'Cadastro apenas no POST autorizado');
$check(!isset($_SESSION['provisoria']) && array_keys($_SESSION)===['auth_token','csrf'],'Provisória não persiste em sessão');
$before=$counts();ob_start();$controller->create();$body=ob_get_clean();
$check(http_response_code()===422 && $before===$counts() && strpos($body,'id="senha-provisoria"')===false,'Reenvio não duplica nem reexibe senha');
$restrictedToken=$auth->login($input['login'],$out['provisoria']);
// Concluir a troca somente na fixture para isolar a barreira de permissão.
$pdo->exec('UPDATE usuario SET troca_senha_obrigatoria=0 WHERE id='.(int)$id);
$_SESSION=['auth_token'=>$restrictedToken];http_response_code(200);ob_start();$controller->index();ob_end_clean();
$check(http_response_code()===403,'URL conhecida não concede listagem');
$_SESSION=[];http_response_code(200);ob_start();$controller->newForm();ob_end_clean();
$check(http_response_code()===303,'Rota administrativa exige sessão');
$pdo->falharSql='INSERT INTO auditoria';$before=$counts();
$reject(static fn()=>$service->create(1,array_replace($input,['login'=>'rollback-fixture'])),PDOException::class,'Falha de auditoria aborta cadastro');
$check($counts()===$before,'Conta e histórico revertidos na mesma transação');$pdo->falharSql=null;
$pdo->falharConexao=true;ob_start();try{$service->listing(1,[]);}catch(PDOException $e){ErrorHandler::handle($e);}$safe=ob_get_clean();
$check(http_response_code()===500 && strpos($safe,'PDOException')===false,'Banco indisponível não vaza SQL');$pdo->falharConexao=false;
define('COGRAN_ROOT',dirname(__DIR__,2));$config=['base_path'=>'/cogran/public'];$router=new Router($config['base_path']);require COGRAN_ROOT.'/routes/web.php';
$property=new ReflectionProperty(Router::class,'routes');$property->setAccessible(true);$map=$property->getValue($router);
foreach(['GET /usuarios'=>'index','GET /usuarios/novo'=>'newForm','POST /usuarios'=>'create'] as $route=>$method)$check(isset($map[$route])&&$map[$route][0] instanceof UsuarioController&&$map[$route][1]===$method,'Mapa real de rotas administrativas');
$check(isset($map['POST /usuarios/editar'],$map['POST /usuarios/situacao'],$map['GET /usuarios/situacao']),'RF004/RF005 integrados com rotas estáticas');
ob_end_clean();
echo "RF003 isolado: $checks verificações aprovadas; nenhum usuário criado no MariaDB.\n";
