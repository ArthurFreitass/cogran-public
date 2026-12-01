<?php
declare(strict_types=1);

// Servidor efêmero de teste: somente SQLite em memória, sem config/database.php.
// Nunca usa cookies, contas ou sessões reais. Não é uma rota da aplicação.
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($path === '/__fixture_health') {
        echo 'fixture-isolada';
        exit;
    }
    $cargoRoutes=['/cogran/public/cargos'=>['index',null],'/cogran/public/cargos/novo'=>['newForm','create'],
        '/cogran/public/cargos/editar'=>['editForm','update'],'/cogran/public/cargos/clonar'=>['cloneForm','cloneRole'],
        '/cogran/public/cargos/inativar'=>['deactivateForm','deactivate']];
    if (!isset($cargoRoutes[$path])&&!in_array($path, ['/cogran/public/usuarios/editar','/cogran/public/usuarios/situacao','/cogran/public/usuarios/redefinir-senha'], true)) {
        http_response_code(404);
        exit;
    }
    require dirname(__DIR__) . '/support/memoria_m1.php';
    \Cogran\Core\ErrorHandler::register();
    [$pdo, $password, $policy] = memoriaM1();
    $pdo->prepare('INSERT INTO usuario(nome,login,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,2,1,0,?)')
        ->execute(['Conta HTTP ficticia', 'http-fixture', '2033-01-01 00:00:00']);
    $auth = new \Cogran\Services\AutenticacaoService($pdo, $policy);
    $_SESSION = ['auth_token'=>$auth->login('admin-fixture', $password), 'csrf'=>str_repeat('1', 64)];
    if($path==='/cogran/public/usuarios/redefinir-senha'){
        // Estado determinístico entre requisições HTTP independentes; sem senha utilizável.
        // Hashes adaptativos e reenvio no mesmo banco são cobertos em redefinicao_senhas.php.
        $pdo->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute(['fixture-sem-credencial-utilizavel']);
    }
    if(isset($cargoRoutes[$path])){
        $pdo->exec('ALTER TABLE cargo ADD COLUMN descricao TEXT; ALTER TABLE permissao ADD COLUMN descricao TEXT; UPDATE permissao SET descricao=codigo;');
        $pdo->prepare('INSERT INTO cargo(nome,descricao,ativo) VALUES(?,?,1)')->execute(['Cargo HTTP ficticio','Sem usuarios']);
        if(($_GET['cenario']??'')==='conflito')$pdo->prepare('UPDATE cargo SET nome=? WHERE id=2')->execute(['Cargo A ficticio']);
        if(($_GET['cenario']??'')==='sem_permissao'){
            $pdo->prepare('UPDATE usuario SET senha_hash=? WHERE id=2')->execute([password_hash($password,PASSWORD_DEFAULT)]);
            $_SESSION['auth_token']=$auth->login('http-fixture',$password);
        }
        $controller=new \Cogran\Controllers\CargoPermissaoController('/cogran/public',$policy,$auth,new \Cogran\Services\CargoService($pdo,$policy));
        $method=$_SERVER['REQUEST_METHOD']==='GET'?$cargoRoutes[$path][0]:($_SERVER['REQUEST_METHOD']==='POST'?$cargoRoutes[$path][1]:null);
        if($method===null)http_response_code(405);else $controller->$method();
        exit;
    }
    $controller = new \Cogran\Controllers\UsuarioController('/cogran/public', $policy, $auth,
        new \Cogran\Services\UsuarioService($pdo, $policy));
    // Simula A já confirmada quando B envia o formulário antigo, só nesta memória.
    if (($_GET['cenario'] ?? '') === 'conflito') {
        $pdo->prepare('UPDATE usuario SET nome=? WHERE id=2')->execute(['Alteracao A ficticia']);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if($path==='/cogran/public/usuarios/redefinir-senha')$controller->resetForm();
        elseif($path==='/cogran/public/usuarios/situacao')$controller->stateForm();else $controller->editForm();
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if($path==='/cogran/public/usuarios/redefinir-senha')$controller->resetPassword();
        elseif($path==='/cogran/public/usuarios/situacao')$controller->changeState();else $controller->update();
    } else {
        http_response_code(405);
    }
    exit;
}

$checks = 0;
$exitCode = 0;
$process = null;
$pipes = [];
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException($label);
    $checks++;
};
try {
    // Escolhe uma porta local livre. A verificação de saúde também identifica o fixture.
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    if ($socket === false) throw new RuntimeException('Porta de teste indisponível.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr($address, strrpos($address, ':') + 1);
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, __FILE__],
        [0=>['pipe','r'], 1=>['file',$null,'a'], 2=>['file',$null,'a']],
        $pipes, dirname(__DIR__, 2), null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Servidor isolado indisponível.');
    fclose($pipes[0]);
    $request = static function (string $path, ?array $data = null) use ($port): array {
        $curl = curl_init('http://127.0.0.1:'.$port.$path);
        $headers = [];
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>1, CURLOPT_TIMEOUT=>10, CURLOPT_PROXY=>'',
            CURLOPT_HEADERFUNCTION=>static function ($handle, string $line) use (&$headers): int {
                $headers[] = trim($line);
                return strlen($line);
            }]);
        if ($data !== null) curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($data)]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return [$status, is_string($body) ? $body : '', implode("\n", $headers)];
    };
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        [$status, $body] = $request('/__fixture_health');
        if ($status === 200 && $body === 'fixture-isolada') { $ready = true; break; }
        usleep(100000);
    }
    if (!$ready) throw new RuntimeException('Servidor isolado não iniciou.');
    $url = '/cogran/public/usuarios/editar?id=2';
    [$status, $body] = $request($url);
    $assert($status === 200, 'GET de formulário fictício');
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $body, $csrf);
    preg_match('/name="_versao" value="([a-f0-9]+)"/', $body, $version);
    $assert(isset($csrf[1], $version[1]), 'Tokens somente no fixture, sem impressão');
    $input = ['_csrf'=>$csrf[1], '_versao'=>$version[1], 'nome'=>'Nome HTTP ficticio',
        'login'=>'http-fixture', 'email'=>'', 'matricula'=>'', 'cargo_id'=>'2'];
    [$status, , $headers] = $request($url, $input);
    $assert($status === 303, 'POST válido usa 303');
    $assert(strpos($headers, 'Location: /cogran/public/usuarios') !== false, 'Destino HTTP real do redirect é listagem');
    [$status, $body] = $request($url, array_replace($input, ['email'=>'invalido']));
    $assert($status === 422 && strpos($body, 'Informe um e-mail válido') !== false, '422 com mensagem de validação');
    $assert(strpos($body, 'value="Nome HTTP ficticio"') !== false, '422 preserva nome digitado');
    $assert(preg_match('/<select[^>]*id="cargo_id"[^>]*aria-describedby="cadastro-erro"/', $body) === 1, 'Cargo associado ao aviso');
    [$status, $body] = $request($url.'&cenario=conflito', $input);
    $assert($status === 409 && strpos($body, 'Reabrir com os dados atuais') !== false, 'HTTP 409 com recuperação');
    $assert(strpos($body, 'data-loading-form') === false && strpos($body, 'role="alert"') !== false, 'Conflito acessível sem formulário antigo');
    $assert($request('/cogran/public/usuarios/editar?id=999')[0] === 404, 'Usuário inexistente');
    $assert($request('/cogran/public/usuarios/editar?id=0')[0] === 400, 'ID inválido');
    $url='/cogran/public/usuarios/situacao?id=2';
    [$status,$body]=$request($url.'&acao=desativar');
    $assert($status===200 && strpos($body,'name="motivo"')!==false,'RF005 GET somente confirmação');
    preg_match('/name="_csrf" value="([a-f0-9]+)"/',$body,$csrf);
    preg_match('/name="_versao" value="([a-f0-9]+)"/',$body,$version);
    $input=['_csrf'=>$csrf[1],'_versao'=>$version[1],'acao'=>'desativar','confirmar'=>'1','motivo'=>'Motivo HTTP ficticio'];
    [$status,,$headers]=$request($url,$input);
    $assert($status===303 && strpos($headers,'Location: /cogran/public/usuarios')!==false,'RF005 POST válido e redirect');
    [$status,$body]=$request($url,array_replace($input,['motivo'=>'']));
    $assert($status===422 && strpos($body,'role="alert"')!==false,'RF005 motivo obrigatório');
    $assert($request($url,array_replace($input,['_csrf'=>'incorreto']))[0]===403,'RF005 CSRF');
    [$status,$body]=$request($url.'&cenario=conflito',$input);
    $assert($status===409 && strpos($body,'Reabrir')!==false,'RF005 HTTP conflito');
    $assert($request('/cogran/public/usuarios/situacao?id=999')[0]===404,'RF005 alvo inexistente');
    $url='/cogran/public/cargos/novo';[$status,$body]=$request($url);
    $assert($status===200&&strpos($body,'permissoes[')!==false,'RF006 formulário do catálogo');
    preg_match('/name="_csrf" value="([a-f0-9]+)"/',$body,$csrf);preg_match('/name="_versao" value="([a-f0-9]+)"/',$body,$version);
    $input=['_csrf'=>$csrf[1],'_versao'=>$version[1],'confirmar'=>'1','nome'=>'Cargo HTTP novo','descricao'=>'Teste ficticio','ativo'=>'1','permissoes'=>['1'=>'REDUZIDO']];
    [$status,,$headers]=$request($url,$input);$assert($status===303&&strpos($headers,'Location: /cogran/public/cargos')!==false,'RF006 criação PRG');
    $assert($request($url,array_replace($input,['permissoes'=>['2'=>'CONSUMO']]))[0]===422,'RF006 escopo inválido');
    $assert($request($url,array_replace($input,['_csrf'=>'invalido']))[0]===403,'RF006 CSRF');
    $assert($request('/cogran/public/cargos?cenario=sem_permissao')[0]===403,'RF006 RBAC no endpoint');
    $assert($request('/cogran/public/cargos/editar?id=999')[0]===404,'RF006 inexistente');
    $assert($request('/cogran/public/cargos/inativar?id=1')[0]===403,'RF006 protege Administrador');
    $url='/cogran/public/cargos/editar?id=2';[, $body]=$request($url);preg_match('/name="_versao" value="([a-f0-9]+)"/',$body,$version);$input['_versao']=$version[1];
    $assert($request($url.'&cenario=conflito',$input)[0]===409,'RF006 conflito HTTP');
    $url='/cogran/public/cargos/clonar?id=2';[, $body]=$request($url);preg_match('/name="_versao" value="([a-f0-9]+)"/',$body,$version);$input['_versao']=$version[1];
    $assert($request($url,$input)[0]===303,'RF006 clonagem HTTP');
    $url='/cogran/public/cargos/inativar?id=4';[, $body]=$request($url);preg_match('/name="_versao" value="([a-f0-9]+)"/',$body,$version);
    $assert($request($url,['_csrf'=>$csrf[1],'_versao'=>$version[1],'confirmar'=>'1'])[0]===303,'RF006 inativação HTTP');
    $url='/cogran/public/usuarios/redefinir-senha?id=2';[$status,$body,$headers]=$request($url);
    $assert($status===200&&strpos($body,'data-secret-value')===false,'RF007 confirmação sem provisória');
    $assert(stripos($headers,'Cache-Control: no-store, private, max-age=0')!==false&&stripos($headers,'Referrer-Policy: no-referrer')!==false,'RF007 headers da confirmação');
    preg_match('/name="_csrf" value="([a-f0-9]+)"/',$body,$csrf);preg_match('/name="_versao" value="([a-f0-9]+)"/',$body,$version);
    $input=['_csrf'=>$csrf[1],'_versao'=>$version[1],'confirmar'=>'1'];
    [$status,$body,$headers]=$request($url,$input);
    $assert($status===200&&strpos($body,'data-one-time-secret')!==false,'RF007 resposta única após commit');
    $assert(stripos($headers,'Cache-Control: no-store, private, max-age=0')!==false&&stripos($headers,'Pragma: no-cache')!==false&&stripos($headers,'Expires: 0')!==false,'RF007 resultado sem cache');
    $assert(stripos($headers,'Referrer-Policy: no-referrer')!==false&&stripos($headers,'Location:')===false,'RF007 sem segredo em redirect');
    $assert($request($url,array_replace($input,['_csrf'=>'invalido']))[0]===403,'RF007 CSRF inválido');
    [$status,$body]=$request($url,['_csrf'=>$csrf[1],'_versao'=>$version[1]]);
    $assert($status===422&&strpos($body,'data-secret-value')===false,'RF007 confirmação obrigatória');
    [$status,$body]=$request($url.'&cenario=conflito',$input);
    $assert($status===409&&strpos($body,'data-secret-value')===false&&strpos($body,'Reabrir')!==false,'RF007 conflito sem nova credencial');
    $assert($request('/cogran/public/usuarios/redefinir-senha?id=1')[0]===403,'RF007 conta própria negada');
    $assert($request('/cogran/public/usuarios/redefinir-senha?id=999')[0]===404,'RF007 inexistente');
    $assert($request('/cogran/public/usuarios/redefinir-senha?id=0')[0]===400,'RF007 ID inválido');
    echo "M1 HTTP isolado: $checks verificações aprovadas; sem MariaDB.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "RF004 HTTP isolado: falha na preparação ou nas verificações; sem escrita MariaDB.\n");
    $exitCode = 1;
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
}
exit($exitCode);
