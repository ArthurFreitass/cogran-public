<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('zend.exception_ignore_args', '1');
ini_set('display_errors', '0');
ini_set('log_errors', '0');
if (($argv[1] ?? '') !== '--entrada-segura') {
    fwrite(STDERR, "Execute scripts/instalar_banco.ps1. Nenhuma alteração realizada.\n"); exit(1);
}
// Schema consolidado e seeds técnicos, exclusivamente para banco novo.
require __DIR__.'/lib/InstalacaoNova.php';
try {
    $data = json_decode((string)stream_get_contents(STDIN, 16384), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Entrada inválida.');
    $result = InstalacaoNova::install($data, dirname(__DIR__));
    unset($data);
    echo json_encode($result, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, ($e instanceof PDOException || $e instanceof JsonException ? 'Não foi possível instalar. Confira servidor, credenciais e entrada; nenhuma repetição automática.' : $e->getMessage()).PHP_EOL);
    exit(1);
}
