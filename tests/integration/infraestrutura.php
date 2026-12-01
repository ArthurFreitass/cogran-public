<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/Core/Autoload.php';

use Cogran\Core\Router;
use Cogran\Core\View;
use Cogran\Core\ErrorHandler;

$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}

// Capturar saída mantém headers disponíveis durante todos os cenários CLI.
ob_start();
function dispatch(string $uri, string $method = 'GET', string $base = '/cogran/public'): array
{
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['REQUEST_METHOD'] = $method;
    http_response_code(200);
    $router = new Router($base);
    $router->get('/', static function (): void { echo 'inicio'; });
    $router->get('/login', static function (): void { echo 'login'; });
    ob_start();
    $router->dispatch();
    return [http_response_code(), ob_get_clean()];
}
check(dispatch('/cogran/public') === [200, 'inicio'], 'Raiz sem barra');
check(dispatch('/cogran/public/') === [200, 'inicio'], 'Raiz com barra');
check(dispatch('/cogran/public/login?origem=teste') === [200, 'login'], 'Query string');
check(dispatch('/login', 'GET', '') === [200, 'login'], 'DocumentRoot em public');
check(dispatch('/login')[0] === 404, 'Recusar caminho fora da base');
check(dispatch('/cogran/publicidade/login')[0] === 404, 'Respeitar limite da base');
check(dispatch('/cogran/public/ausente')[0] === 404, 'Rota ausente');
check(dispatch('/cogran/public/login', 'POST')[0] === 405, 'Método inválido');
[$status, $body] = dispatch('/cogran/public/api/v1/ausente');
check($status === 404 && json_decode($body, true)['sucesso'] === false, 'Erro API em JSON');
check(View::escape('<script>"&') === '&lt;script&gt;&quot;&amp;', 'Escape HTML');
try {
    View::render('../config/database');
    throw new RuntimeException('View aceitou travessia de diretório');
} catch (InvalidArgumentException $error) {
    check(true, 'Travessia bloqueada');
}
ob_start();
View::render('auth/login');
$html = ob_get_clean();
check(strpos($html, 'COGRAN') !== false, 'Renderização da view existente');
foreach (['/cogran/public/login', '/cogran/public/api/v1/teste'] as $uri) {
    $_SERVER['REQUEST_URI'] = $uri;
    ob_start();
    ErrorHandler::handle(new RuntimeException('SEGREDO_NAO_EXIBIR'));
    $body = ob_get_clean();
    check(http_response_code() === 500 && strpos($body, 'SEGREDO_NAO_EXIBIR') === false, 'Erro seguro');
}
ob_end_clean();
echo "Verificações aprovadas: $checks\n";
