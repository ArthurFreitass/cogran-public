<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
// Apenas metadados do console. Nunca carrega banco nem solicita segredos.
$ps='[Console]::Out.Write([Console]::IsInputRedirected)';
if (($argv[1]??'')==='--ler') {
    fwrite(STDOUT,"Digite apenas uma palavra FICTÍCIA e Enter; sem banco.\n");
    $ps= <<<'PS'
try {
 $s=New-Object Security.SecureString
 while($true) { $k=[Console]::ReadKey($true);if($k.Key -eq 'Enter'){break};if($k.Key -eq 'Escape'){exit 2};if(-not [char]::IsControl($k.KeyChar)){$s.AppendChar($k.KeyChar)} }
 $ptr=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($s)
 try {[Console]::Out.Write('CAPTURA_OK')} finally {[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr);$s.Dispose()}
} catch { [Console]::Out.Write($_.Exception.GetType().Name);exit 3 }
PS;
}
$command=['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-EncodedCommand',base64_encode(mb_convert_encoding($ps,'UTF-16LE','UTF-8'))];
$process=proc_open($command,[0=>STDIN,1=>['pipe','w'],2=>['pipe','w']],$pipes);
if (!is_resource($process)) { echo "Falha ao iniciar PowerShell.\n"; exit(1); }
$out=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]);
fclose($pipes[1]); fclose($pipes[2]); $status=proc_close($process);
echo json_encode(['php_tty'=>stream_isatty(STDIN),'filho_stdin_redirecionado'=>trim($out),'status'=>$status,'stderr_presente'=>$error!=='']).PHP_EOL;
