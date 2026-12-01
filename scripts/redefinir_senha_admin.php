<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit('Acesso negado'); }
ini_set('display_errors','0');
ini_set('log_errors','0');
ini_set('zend.exception_ignore_args','1');
if (count($argv)!==2 || $argv[1]!=='--pipe-local' || stream_isatty(STDIN)) {
    fwrite(STDERR,"Execute no PowerShell: powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\\scripts\\redefinir_senha_admin.ps1\nPara testar sem banco, acrescente -Modo Diagnostico.\n");
    exit(1);
}
require dirname(__DIR__).'/app/Core/Autoload.php';
require __DIR__.'/lib/RecuperacaoAdmin.php';
require __DIR__.'/lib/ProtocoloRecuperacao.php';
exit(ProtocoloRecuperacao::executar(
    static fn()=>fgets(STDIN,16385),
    static function(array $message): void {fwrite(STDOUT,json_encode($message,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE).PHP_EOL);fflush(STDOUT);},
    static fn()=>new RecuperacaoAdmin(\Cogran\Core\Database::connect(),require dirname(__DIR__).'/config/auth.php')
));
