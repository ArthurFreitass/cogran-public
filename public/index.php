<?php
declare(strict_types=1);
define('COGRAN_ROOT', dirname(__DIR__));
require COGRAN_ROOT . '/app/Core/Autoload.php';
\Cogran\Core\ErrorHandler::register();
$demo = \Cogran\Core\LocalDemo::enabled();
if ($demo) {
    \Cogran\Core\LocalDemo::config();
    $config = ['base_path'=>'','timezone'=>'UTC','debug'=>false];
} else {
$configFile = COGRAN_ROOT . '/config/app.php';
$config = is_file($configFile)
    ? require $configFile
    : require COGRAN_ROOT . '/config/app.example.php';
}
if (!is_array($config)) {
    throw new \RuntimeException('Configuração da aplicação inválida.');
}
date_default_timezone_set($config['timezone'] ?? 'UTC');
$authPolicy = require COGRAN_ROOT . '/config/auth.php';
\Cogran\Core\Session::start($config['base_path'] ?? '/cogran/public', (int)$authPolicy['duracao_maxima_segundos'], $demo ? 'COGRANDEMOSESSID' : 'COGRANSESSID', $demo ? \Cogran\Core\LocalDemo::privateDirectory('sessions') : null);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
$router = new \Cogran\Core\Router($config['base_path'] ?? '/cogran/public');
require COGRAN_ROOT . '/routes/web.php';
// A aplicação pública utiliza as rotas web; não oferece uma API REST.
$router->dispatch();
