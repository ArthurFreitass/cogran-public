<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$dir=realpath(sys_get_temp_dir()).'/cogran-m7-http-'.bin2hex(random_bytes(16));mkdir($dir,0700);$server=null;$p=null;$checks=0;$failed=0;
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0');$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);if(in_array($port,[80,443,3306],true))throw new RuntimeException('Porta protegida');
    $env=getenv();$env['COGRAN_M7_FIXTURE_DB']=$dir.'/fixture.sqlite';$server=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'tests/integration/http_m7_isolado.php'],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$dir.'/server.err','a']],$pipes,dirname(__DIR__,2),$env,['bypass_shell'=>true]);fclose($pipes[0]);
    $request=static function(string $path,string $profile='admin',?array $post=null)use($port){$c=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>'m7_profile='.$profile]);if($post!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);$body=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,(string)$body];};
    $check=static function(bool $ok,string $label)use(&$checks){if(!$ok)throw new RuntimeException($label);$checks++;};
    for($i=0;$i<50;$i++){if($request('/dashboard')[0]===200)break;usleep(100000);}
    foreach(['admin','gestor','operador','supervisor','auditor'] as $profile){[$status,$html]=$request('/dashboard',$profile);$check($status===200&&!str_contains($html,'SQLSTATE'),'Painel '.$profile);$check(!str_contains($html,'Indicadores em desenvolvimento'),'Painel integrado '.$profile);}
    $check($request('/dashboard','sem_sessao')[0]===303,'Sessão obrigatória');
    foreach(['/alertas','/cronograma'] as $path)$check($request($path,'sem_sessao')[0]===303,'Sessão obrigatória '.$path);
    foreach(['operador','supervisor'] as $profile){$check(!str_contains($request('/dashboard',$profile)[1],'Valor do estoque'),'Financeiro omitido '.$profile);$check($request('/cronograma',$profile)[0]===403,'Cronograma restrito '.$profile);$check(!str_contains($request('/alertas',$profile)[1],'action="/cogran/public/alertas/avaliar"'),'Ação não oferecida '.$profile);}
    foreach(['/alertas','/cronograma','/dashboard?scenario=empty','/dashboard?insumo_id=1'] as $path)$check($request($path)[0]===200,'View '.$path);
    $check($request('/dashboard?scenario=error')[0]===422,'Erro de filtro compreensível');$check($request('/dashboard?campo_extra=1')[0]===422,'Whitelist de filtros');
    $p=new PDO('sqlite:'.$dir.'/fixture.sqlite');$before=$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn();
    foreach(['operador','supervisor','auditor'] as $profile)$check($request('/alertas/avaliar',$profile,['_csrf'=>str_repeat('7',64)])[0]===403,'Backend avaliação negado '.$profile);
    foreach(['operador','supervisor','auditor'] as $profile)foreach(['reconhecer','prazos'] as $action){$in=['_csrf'=>str_repeat('7',64)]+($action==='reconhecer'?['id'=>'1']:['_versao'=>'invalida','prazo_ajuste'=>'3','prazo_inventario'=>'20']);$check($request('/alertas/'.$action,$profile,$in)[0]===403,'Backend '.$action.' negado '.$profile);}
    $check($request('/alertas/avaliar','admin',['_csrf'=>'invalido'])[0]===403,'CSRF obrigatório');
    foreach(['reconhecer','prazos'] as $action)$check($request('/alertas/'.$action,'admin',['_csrf'=>'invalido'])[0]===403,'CSRF obrigatório '.$action);
    foreach(['/cronograma?horizonte=367','/dashboard?categoria_id%5B%5D=1','/dashboard?insumo_id=1%20OR%201=1','/alertas?tipo=TIPO_INEXISTENTE'] as $path)$check($request($path)[0]===422,'Parâmetros inválidos rejeitados '.$path);
    $check($request('/alertas/avaliar','admin',['_csrf'=>str_repeat('7',64)])[0]===303,'Avaliação explícita');
    $id=(string)$p->query("SELECT id FROM alerta WHERE situacao='ATIVO' LIMIT 1")->fetchColumn();$check($request('/alertas/reconhecer','admin',['_csrf'=>str_repeat('7',64),'id'=>$id])[0]===303,'Reconhecimento autorizado');
    $check($p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===$before,'Painel/ações não movimentam estoque');
    $html=$request('/dashboard')[1];$check(str_contains($html,'data-m7-charts')&&str_contains($html,'m7-series'),'Gráfico com dados da fixture');
    $check(str_contains($request('/dashboard?scenario=empty')[1],'Sem base de consumo'),'Estado vazio sem gráfico artificial');
    $p->prepare('UPDATE insumo SET nome=? WHERE id=1')->execute(['<script>window.m7Xss=1</script>']);$html=$request('/dashboard')[1];$check(str_contains($html,'&lt;script&gt;window.m7Xss')&&!str_contains($html,'<script>window.m7Xss'),'Nomes de insumos escapados na interface');
    echo "M7 HTTP: $checks verificações aprovadas em SQLite isolado.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,$e->getMessage()."\n");if(is_file($dir.'/server.err'))foreach(file($dir.'/server.err') as $line)if(preg_match('/COGRAN M7|PHP (Fatal|Warning|Parse)/',$line))fwrite(STDERR,$line);}
finally{if(is_resource($server)){proc_terminate($server);proc_close($server);}$p=null;if(strcasecmp(dirname($dir),realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m7-http-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('Limpeza fora do TEMP');foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('TEMP inesperado');unlink($file);}rmdir($dir);}
exit($failed);
