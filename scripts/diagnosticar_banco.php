<?php
declare(strict_types=1);

// Somente leitura. Não imprime credenciais, hashes ou registros de usuários.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso negado');
}
require dirname(__DIR__) . '/app/Core/Autoload.php';
// Erros da configuração local não podem vazar valores para saída ou logs.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
if (!extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "Extensão pdo_mysql indisponível.\n");
    exit(1);
}
if (!is_file(dirname(__DIR__) . '/config/database.php')) {
    fwrite(STDERR, "Configuração local ausente. Configure config/database.php sem publicar credenciais.\n");
    exit(1);
}
$stage = 'configuracao';
try {
    $cfg = require dirname(__DIR__) . '/config/database.php';
    if (!is_array($cfg)) {
        throw new RuntimeException('Configuração inválida.');
    }
    foreach (['host', 'port', 'name', 'username', 'password'] as $key) {
        if (!isset($cfg[$key]) || !is_string($cfg[$key])) {
            throw new RuntimeException('Configuração inválida.');
        }
    }
    if ($cfg['host'] === '' || $cfg['name'] === ''
        || preg_match('/[;\x00-\x20]/', $cfg['host'] . $cfg['name'])
        || !ctype_digit($cfg['port']) || (int) $cfg['port'] < 1 || (int) $cfg['port'] > 65535) {
        throw new RuntimeException('Configuração inválida.');
    }
    $stage = 'conexao';
    \Cogran\Core\DatabaseDiagnostic::checkGreeting($cfg['host'], $cfg['port']);
    $pdo = \Cogran\Core\Database::connect();
    $version = $pdo->query('SELECT VERSION()')->fetchColumn();
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    // Ler apenas as declarações; nunca executar/importar este arquivo SQL.
    $schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
    if ($schema === false || !preg_match_all('/^CREATE TABLE\s+`?([a-z_]+)`?\s*\(/m', $schema, $matches)) {
        throw new RuntimeException('Modelo indisponível para comparação.');
    }
    $required = $matches[1];
    $missing = array_diff($required, $tables);
    fwrite(STDOUT, 'Conexão PDO disponível. Versão: ' . $version . "\n");
    fwrite(STDOUT, 'Tabelas encontradas: ' . count($tables) . "\n");
    if ($missing !== []) {
        fwrite(STDERR, 'Tabelas do modelo ausentes: ' . implode(', ', $missing) . "\n");
        exit(1);
    }
    fwrite(STDOUT, 'Tabelas do modelo presentes: ' . count($required) . ". Colunas, relacionamentos e regras ainda exigem comparação com o modelo.\n");
} catch (Throwable $error) {
    $category = $stage === 'configuracao'
        ? 'Configuração inválida. Confira as chaves host, port, name, username e password.'
        : \Cogran\Core\DatabaseDiagnostic::category($error);
    fwrite(STDERR, $category . "\n");
    exit(1);
}
