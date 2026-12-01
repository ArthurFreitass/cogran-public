<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$process=null;$dir=null;$checks=0;$failed=0;
try{
    $temp=realpath(sys_get_temp_dir());$dir=$temp.DIRECTORY_SEPARATOR.'cogran-m4-http-'.bin2hex(random_bytes(16));if(file_exists($dir)||strcasecmp(dirname($dir),$temp)!==0)throw new RuntimeException('TEMP inválido.');mkdir($dir);
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);if(in_array($port,[80,443,3306],true))throw new RuntimeException('Porta protegida.');
    $env=getenv();$env['COGRAN_M4_FIXTURE_DB']=$dir.'/fixture.sqlite';$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'tests/integration/http_m4_isolado.php'],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$null,'a']],$pipes,dirname(__DIR__,2),$env,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Fixture indisponível.');fclose($pipes[0]);
    $request=static function(string $path,string $profile='admin',?array $data=null)use($port):array{$c=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);$headers=[];curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>'m4_profile='.$profile,CURLOPT_HEADERFUNCTION=>static function($c,$line)use(&$headers){$headers[]=trim($line);return strlen($line);}]);if($data!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);$body=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,(string)$body,implode("\n",$headers)];};
    $check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
    $parse=static function(string $body,string $action):array{$doc=new DOMDocument();$previous=libxml_use_internal_errors(true);$doc->loadHTML('<?xml encoding="UTF-8">'.$body);libxml_clear_errors();libxml_use_internal_errors($previous);$x=new DOMXPath($doc);$data=[];foreach($x->query('//main//form[contains(@action,"'.$action.'")]//input[@type="hidden"]') as $e)$data[$e->getAttribute('name')]=$e->getAttribute('value');return $data;};
    for($n=0;$n<60;$n++){if($request('/inventarios')[0]===200)break;usleep(100000);}
    [$status,$body]=$request('/ajustes/detalhes?id=1');$check($status===200,'Detalhe pendente para aprovador');$decision=$parse($body,'decidir')+['decisao'=>'APROVADO','quantidade'=>'-2.50','motivo_decisao'=>'Ensaio HTTP sintético','confirmar'=>'1'];
    foreach(['supervisor','operador','auditor','negado','proprias'] as $profile)$check($request('/ajustes/decidir?id=1',$profile,$decision)[0]===403,'POST aprovação sem permissão: '.$profile);
    $check($request('/ajustes/decidir?id=1','sem_sessao',$decision)[0]===303,'POST aprovação sem autenticação redireciona');
    $noCsrf=$decision;unset($noCsrf['_csrf']);$check($request('/ajustes/decidir?id=1','admin',$noCsrf)[0]===403,'POST sem CSRF');$check($request('/ajustes/decidir?id=1','admin',array_replace($decision,['_csrf'=>'invalido']))[0]===403,'POST com CSRF inválido');
    $check($request('/ajustes/decidir?id=2','admin',$decision)[0]===403,'Autoaprovação negada antes da versão');
    $check($request('/ajustes/decidir?id=1','admin',$decision)[0]===303,'Aprovação por usuário diferente');
    $check($request('/ajustes/decidir?id=1','admin',$decision)[0]===409,'Aprovação repetida conflita');
    [$status,$body]=$request('/ajustes/detalhes?id=1');$check($status===200&&strpos($body,'Movimentação AJUSTE vinculada')!==false,'Decisão e movimento no histórico');
    [$status,$body]=$request('/ajustes/detalhes?id=2','gestor');$reject=$parse($body,'decidir')+['decisao'=>'REJEITADO','quantidade'=>'','motivo_decisao'=>'Rejeição sintética','confirmar'=>'1'];$check($request('/ajustes/decidir?id=2','gestor',$reject)[0]===303,'Rejeição por outro usuário');$check($request('/ajustes/decidir?id=2','gestor',array_replace($reject,['decisao'=>'APROVADO','quantidade'=>'1']))[0]===409,'Rejeitada não pode ser aprovada depois');
    $check($request('/ajustes/detalhes?id=1','proprias')[0]===403,'IDOR de solicitação alheia no escopo próprio');
    foreach(['/inventarios/divergencias','/inventarios/divergencias/detalhes?id=1','/inventarios/encerrar?id=2','/inventarios/contagem?id=2'] as $path)$check($request($path,'supervisor')[0]===403,'Rota restrita para Supervisor: '.$path);
    [$status,$body]=$request('/inventarios/detalhes?id=1','supervisor');$check($status===200&&strpos($body,'12.5000')===false&&strpos($body,'custo_unitario_corte')===false,'Supervisor recebe somente projeção permitida');
    [$status,$body]=$request('/inventarios/contagem?id=2','operador');$check($status===200&&strpos($body,'12.5000')===false&&strpos($body,'saldo_virtual_corte')===false,'Contagem cega no HTML');$count=$parse($body,'contagem')+['contagens'=>['2'=>['quantidade'=>'0','observacao'=>'']]];
    $check($request('/inventarios/contagem?id=2','operador',$count)[0]===303,'Zero aceito no endpoint');$check($request('/inventarios/contagem?id=2','operador',$count)[0]===409,'Reenvio de contagem não duplica versão');
    [$status,$body]=$request('/inventarios/contagem?id=2','operador');$fresh=$parse($body,'contagem');foreach(['-1','1.001','abc','999999999999999'] as $bad)$check($request('/inventarios/contagem?id=2','operador',$fresh+['contagens'=>['2'=>['quantidade'=>$bad,'observacao'=>'']]])[0]===422,'Quantidade inválida no endpoint');
    $check($request('/inventarios/contagem?id=1','admin',$fresh+['contagens'=>['1'=>['quantidade'=>'1','observacao'=>'']]])[0]===409,'Endpoint bloqueia contagem após fechamento');
    [$status,$body]=$request('/inventarios/detalhes?id=1');$check($status===200&&strpos($body,'&lt;script&gt;')!==false&&strpos($body,'<script>window.m4Xss')===false,'Observação escapada no histórico');
    foreach(['/inventarios/detalhes?id=99999','/ajustes/detalhes?id=99999','/inventarios/divergencias/detalhes?id=99999'] as $path){[$status,$body]=$request($path);$check($status===404&&strpos($body,'SQLSTATE')===false,'ID inexistente sem informação interna');}
    $check($request('/inventarios/historico?insumo_id=1%20OR%201=1')[0]===422,'Parâmetro de URL inválido bloqueado');$check($request('/inventarios/divergencias?ordem=valor','operador')[0]===422,'Ordenação monetária negada');$check($request('/inventarios','admin',[])[0]===405,'GET de histórico não aceita POST');
    [$status,$body]=$request('/ajustes');$check($status===200&&strpos($body,'Nova solicitação avulsa')!==false,'Acesso avulso existe com nome explícito');[$status,$body]=$request('/ajustes/novo?insumo_id=1');$check($status===200&&strpos($body,'name="divergencia_id" value=""')!==false,'Formulário avulso sem vínculo');
    echo "Auditoria HTTP M4: $checks verificações aprovadas em PHP/SQLite TEMP, sem Apache ou MariaDB principal.\n";
}catch(Throwable $e){fwrite(STDERR,'Auditoria HTTP M4 FALHA: '.$e->getMessage()."\n");$failed=1;}
finally{
    if(is_resource($process)){proc_terminate($process);proc_close($process);}
    if($dir!==null&&is_dir($dir)){if(strcasecmp(dirname($dir),(string)realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m4-http-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('Limpeza fora do TEMP.');foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('Arquivo TEMP inesperado.');unlink($file);}rmdir($dir);}
}
exit($failed);
