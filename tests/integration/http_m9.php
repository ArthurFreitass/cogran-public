<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$dir=realpath(sys_get_temp_dir()).'/cogran-m9-http-'.bin2hex(random_bytes(16));mkdir($dir,0700);$server=$p=null;$checks=$failed=0;
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);if(in_array($port,[80,443,3306],true))throw new RuntimeException('Porta protegida.');
    $env=getenv();$env['COGRAN_M9_FIXTURE_DB']=$dir.'/fixture.sqlite';$server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'tests/integration/http_m9_isolado.php'],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$dir.'/server.err','a']],$pipes,dirname(__DIR__,2),$env,['bypass_shell'=>true]);fclose($pipes[0]);
    $request=static function(string $path,string $profile='admin',?array $post=null)use($port,$dir):array{$c=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>'m9_profile='.$profile,CURLOPT_COOKIEFILE=>$dir.'/'.$profile.'.cookies',CURLOPT_COOKIEJAR=>$dir.'/'.$profile.'.cookies']);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$raw=curl_exec($c);$size=(int)curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,substr((string)$raw,$size),substr((string)$raw,0,$size)];};
    $check=static function(bool $ok,string $label)use(&$checks){if(!$ok)throw new RuntimeException($label);$checks++;};
    for($i=0;$i<50;$i++){if($request('/administracao')[0]===200)break;usleep(100000);}
    [$status,$html]=$request('/administracao');$check($status===200&&str_contains($html,'Configurações por área'),'Catálogo administrativo');$check(str_contains($html,'/administracao/parametro?chave=')&&str_contains($html,'/usuarios')&&str_contains($html,'/cargos'),'Integração de usuários/cargos existente');
    foreach(['gestor','auditor','operador','supervisor'] as $role)$check($request('/administracao',$role)[0]===403,'Administração negada '.$role);
    $check($request('/administracao','sem_sessao')[0]===303,'Sessão obrigatória');
    foreach(['admin','auditor','gestor'] as $role)$check($request('/auditoria',$role)[0]===200,'Auditoria autorizada '.$role);
    foreach(['operador','supervisor'] as $role)$check($request('/auditoria',$role)[0]===403,'Auditoria negada '.$role);
    $check($request('/auditoria?entidade=movimentacao','gestor')[0]===422,'Escopo PARAMETROS no backend');
    $check($request('/auditoria?resultado=FALHA')[0]===200,'Filtro de resultado');$check($request('/auditoria?resultado=FALHA&entidade=usuario')[0]===200,'Estado vazio');
    foreach(['/auditoria?acao=DROP%20TABLE','/auditoria?usuario_id[]=1','/auditoria?data_inicio=2026-02-31','/auditoria?direcao=DESC%3BDROP','/administracao/parametro?chave=database_password'] as $bad)$check($request($bad)[0]===422,'Entrada inválida rejeitada');
    [$status,$html]=$request('/administracao/parametro?chave=dias_seguranca');$check($status===200&&str_contains($html,'Histórico de versões'),'Formulário e histórico');preg_match('/name="_versao" value="([a-f0-9]+)"/',$html,$version);
    $input=['_csrf'=>str_repeat('9',64),'_versao'=>$version[1]??'','valor'=>'12','motivo'=>'Homologação exclusivamente sintética HTTP','confirmar'=>'1'];
    $check($request('/administracao/parametro?chave=dias_seguranca','admin',array_replace($input,['_csrf'=>'invalido']))[0]===403,'CSRF alteração');
    $check($request('/administracao/parametro?chave=dias_seguranca','gestor',$input)[0]===403,'POST Gestor negado');
    $check($request('/administracao/parametro?chave=dias_seguranca','admin',array_replace($input,['valor'=>'-1']))[0]===422,'Faixa inválida sem gravação');
    [$status,,$headers]=$request('/administracao/parametro?chave=dias_seguranca','admin',$input);$check($status===303&&str_contains($headers,'/administracao/parametro?chave=dias_seguranca'),'Alteração válida via POST/redirect');
    $check($request('/administracao/parametro?chave=dias_seguranca','admin',$input)[0]===409,'Reenvio obsoleto bloqueado');$check(str_contains($request('/administracao/parametro?chave=dias_seguranca')[1],'Configuração atualizada'),'Feedback de sucesso');
    foreach(['CSV','XLSX'] as $format){[$status,$bytes,$headers]=$request('/auditoria/exportar','gestor',['_csrf'=>str_repeat('9',64),'formato'=>$format]);$check($status===200&&str_contains($headers,'attachment;')&&strlen($bytes)>100,'Exportação '.$format);if($format==='CSV')$check(!str_contains($bytes,'segredo-sintetico-m9')&&!str_contains($bytes,'hash-sintetico-m9'),'Exportação sanitizada');}
    $check($request('/auditoria/exportar','admin',['_csrf'=>'invalido','formato'=>'CSV'])[0]===403,'CSRF exportação');
    $p=new PDO('sqlite:'.$dir.'/fixture.sqlite');$id=(int)$p->query("SELECT id FROM auditoria WHERE entidade='movimentacao' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $check($request('/auditoria/detalhes?id='.$id,'gestor')[0]===404,'IDOR fora do escopo');[$status,$html]=$request('/auditoria/detalhes?id='.$id,'auditor');$check($status===200&&!str_contains($html,'segredo-sintetico-m9')&&!str_contains($html,'hash-sintetico-m9'),'Detalhe autorizado e protegido');
    $check($request('/auditoria/detalhes?id=4294967295')[0]===404,'Registro inexistente');
    foreach(['/auditoria/editar','/auditoria/excluir'] as $path)$check($request($path,'admin',['_csrf'=>str_repeat('9',64)])[0]===404,'Nenhuma rota de mutação de auditoria');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='PARAMETRO_GLOBAL_ALTERADO'")->fetchColumn()===1,'Alteração auditada uma vez');$check((int)$p->query("SELECT COUNT(*) FROM parametro_global WHERE chave='dias_seguranca'")->fetchColumn()===2,'Duas versões sem sobreposição');
    $check($request('/relatorios')[0]===200&&$request('/dashboard')[0]===200,'M7 e M8 integrados preservados');
    echo "M9 HTTP: $checks verificações aprovadas em SQLite isolado.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,$e->getMessage()."\n");if(is_file($dir.'/server.err'))foreach(file($dir.'/server.err') as $line)if(preg_match('/COGRAN M9|PHP (Fatal|Warning|Parse)/',$line))fwrite(STDERR,$line);}
finally{if(is_resource($server)){proc_terminate($server);proc_close($server);}$p=null;if(strcasecmp(dirname($dir),realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m9-http-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('TEMP inesperado.');foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('Arquivo inesperado.');unlink($file);}rmdir($dir);}
exit($failed);
