<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$dir=realpath(sys_get_temp_dir()).'/cogran-m8-http-'.bin2hex(random_bytes(16));mkdir($dir,0700);$server=$p=null;$checks=$failed=0;
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);if(in_array($port,[80,443,3306],true))throw new RuntimeException('Porta protegida.');
    $env=getenv();$env['COGRAN_M8_FIXTURE_DB']=$dir.'/fixture.sqlite';$server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'tests/integration/http_m8_isolado.php'],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$dir.'/server.err','a']],$pipes,dirname(__DIR__,2),$env,['bypass_shell'=>true]);fclose($pipes[0]);
    $request=static function(string $path,string $profile='admin',?array $post=null)use($port,$dir):array{$c=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>'m8_profile='.$profile,CURLOPT_COOKIEFILE=>$dir.'/'.$profile.'.cookies',CURLOPT_COOKIEJAR=>$dir.'/'.$profile.'.cookies']);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$raw=curl_exec($c);$size=(int)curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,substr((string)$raw,$size),substr((string)$raw,0,$size)];};
    $check=static function(bool $ok,string $label)use(&$checks){if(!$ok)throw new RuntimeException($label);$checks++;};
    for($i=0;$i<50;$i++){if($request('/relatorios')[0]===200)break;usleep(100000);}
    foreach(['admin','gestor','auditor','supervisor'] as $profile)$check($request('/relatorios',$profile)[0]===200,'Catálogo '.$profile);
    $check($request('/relatorios','operador')[0]===403,'Operador sem acesso');$check($request('/relatorios','sem_sessao')[0]===303,'Autenticação obrigatória');
    $html=$request('/relatorios','supervisor')[1];$check(str_contains($html,'relatorio=CONSUMO')&&!str_contains($html,'relatorio=ESTOQUE'),'Catálogo restrito Supervisor');
    $base=['_csrf'=>str_repeat('8',64),'relatorio'=>'ESTOQUE'];
    $check($request('/relatorios/gerar','admin',['_csrf'=>'invalido','relatorio'=>'ESTOQUE'])[0]===403,'CSRF geração');
    $check($request('/relatorios/gerar','supervisor',$base)[0]===403,'Backend Supervisor negado');
    foreach(['ESTOQUE','MOVIMENTACOES','CUSTOS','CRITICO','INVENTARIOS','DIVERGENCIAS'] as $type){[$status,$html]=$request('/relatorios/gerar','admin',array_replace($base,['relatorio'=>$type]));$check($status===200&&str_contains($html,'RESULTADO DA CONSULTA'),'Emissão HTTP '.$type);$check(!str_contains($html,'SQLSTATE')&&!str_contains($html,'senha_hash'),'Sem detalhes privados '.$type);}
    $check($request('/relatorios/gerar','admin',$base+['categoria_id'=>['1']])[0]===422,'Array inválido');
    $check($request('/relatorios/gerar','admin',$base+['ordem'=>'id DESC; DROP TABLE usuario'])[0]===422,'Ordenação bloqueada');
    $check($request('/relatorios/gerar','admin',$base+['insumo_id'=>'4294967295'])[0]===200,'Estado vazio');
    $check($request('/relatorios/gerar','admin',['_csrf'=>str_repeat('8',64),'relatorio'=>'MOVIMENTACOES','tipo'=>'CONSUMO'])[0]===200,'Tipo de movimento separado do identificador do relatório');
    $check($request('/relatorios/gerar','admin',['_csrf'=>str_repeat('8',64),'relatorio'=>'MOVIMENTACOES','tipo'=>'ESTOQUE'])[0]===422,'Tipo de movimento inválido não troca o relatório');
    foreach(['CSV','XLSX'] as $format){[$status,$bytes,$headers]=$request('/relatorios/exportar','admin',$base+['formato'=>$format]);$check($status===200&&str_contains($headers,'attachment;')&&strlen($bytes)>100,'Download '.$format);}
    $check($request('/relatorios/imprimir','admin',['_csrf'=>str_repeat('8',64)])[0]===200,'Impressão da última página');
    $check($request('/relatorios/imprimir','auditor',['_csrf'=>str_repeat('8',64)])[0]===403,'Snapshot de outra sessão não disponível');
    foreach(['exportar','imprimir'] as $action)$check($request('/relatorios/'.$action,'admin',['_csrf'=>'invalido'])[0]===403,'CSRF '.$action);
    $p=new PDO('sqlite:'.$dir.'/fixture.sqlite');$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='RELATORIO_EMITIDO'")->fetchColumn()>0,'Emissões auditadas');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='RELATORIO_IMPRESSAO'")->fetchColumn()===1,'Versão imprimível auditada');
    echo "M8 HTTP: $checks verificações aprovadas em SQLite isolado.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,$e->getMessage()."\n");if(is_file($dir.'/server.err'))foreach(file($dir.'/server.err') as $line)if(preg_match('/COGRAN M8|PHP (Fatal|Warning|Parse)/',$line))fwrite(STDERR,$line);}
finally{if(is_resource($server)){proc_terminate($server);proc_close($server);}$p=null;if(strcasecmp(dirname($dir),realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m8-http-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('TEMP inesperado.');foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('Arquivo inesperado.');unlink($file);}rmdir($dir);}
exit($failed);
