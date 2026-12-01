<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$process=null;$dir=null;$checks=0;$failed=0;
try{
    $temp=realpath(sys_get_temp_dir());$dir=$temp.'/cogran-m5-http-'.bin2hex(random_bytes(16));if(file_exists($dir)||strcasecmp(dirname($dir),$temp)!==0)throw new RuntimeException('TEMP inválido.');mkdir($dir);$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);if(in_array($port,[80,443,3306],true))throw new RuntimeException('Porta protegida.');
    $env=getenv();$env['COGRAN_M5_FIXTURE_DB']=$dir.'/fixture.sqlite';$null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';$process=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,'tests/integration/http_m5_isolado.php'],[0=>['pipe','r'],1=>['file',$null,'a'],2=>['file',$dir.'/server.err','a']],$pipes,dirname(__DIR__,2),$env,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Servidor isolado indisponível.');fclose($pipes[0]);
    $request=static function(string $path,string $profile='admin',?array $input=null)use($port):array{$c=curl_init('http://127.0.0.1:'.$port.'/cogran/public'.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>'m5_profile='.$profile]);if($input!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($input)]);$html=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,(string)$html];};
    $check=static function(bool $v,string $why)use(&$checks):void{if(!$v)throw new RuntimeException($why);$checks++;};
    $parse=static function(string $html,string $action=''):array{$d=new DOMDocument();$old=libxml_use_internal_errors(true);$d->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);$x=new DOMXPath($d);$fields=[];foreach($x->query('//main//form'.($action===''?'':'[contains(@action,"'.$action.'")]').'//input[@type="hidden"]') as $i)$fields[$i->getAttribute('name')]=$i->getAttribute('value');return $fields;};
    for($i=0;$i<50;$i++){if($request('/consumo')[0]===200)break;usleep(100000);}
    foreach(['admin','gestor','supervisor','auditor'] as $profile)$check($request('/consumo',$profile)[0]===200,'Índice '.$profile);
    $check($request('/consumo','operador')[0]===403,'Operador sem permissão');$check($request('/consumo','sem_sessao')[0]===303,'Autenticação obrigatória');$check($request('/consumo','sem_estrutura')[0]===503,'M5 falha fechado antes da migração');
    foreach(['/consumo/producao/nova','/consumo/producao?id=1','/consumo/parametros?id=1','/consumo/parametros/historico?id=1','/consumo/efetivo','/consumo/comparar','/consumo/revisao'] as $url){[$code,$html]=$request($url);$check($code===200,'View '.$url);$check(strpos($html,'SQLSTATE')===false&&strpos($html,'<pre>')===false,'Sem SQL/JSON em '.$url);}
    [$code,$html]=$request('/consumo/producao?id=1','gestor');$check(strpos($html,'&lt;script&gt;')!==false&&strpos($html,'<script>window.m5Xss')===false,'XSS na observação');$confirm=$parse($html,'confirmar')+['confirmar'=>'1'];
    foreach(['supervisor','auditor','operador'] as $profile)$check($request('/consumo/producao/confirmar?id=1',$profile,$confirm)[0]===403,'POST sem permissão '.$profile);
    $check($request('/consumo/producao/confirmar?id=1','gestor',array_replace($confirm,['_csrf'=>'invalido']))[0]===403,'CSRF inválido');$missing=$confirm;unset($missing['_csrf']);$check($request('/consumo/producao/confirmar?id=1','gestor',$missing)[0]===403,'CSRF ausente');
    $check($request('/consumo/producao/confirmar?id=1','gestor',$confirm)[0]===303,'Confirmação válida');$check($request('/consumo/producao/confirmar?id=1','gestor',$confirm)[0]===409,'Replay bloqueado');
    [$code,$html]=$request('/consumo/producao?id=1','gestor');
    $check(strpos($html,'/consumo/producao/confirmar?id=1')===false,'Confirmado não exibe confirmação nem seu checkbox');
    $freshConfirm=$parse($html,'anular')+['confirmar'=>'1'];
    $check($request('/consumo/producao/confirmar?id=1','gestor',$freshConfirm)[0]===409,'Backend bloqueia repetição com formulário atualizado');
    [$code,$html]=$request('/consumo/producao?id=3','gestor');
    $check($code===200&&strpos($html,'/consumo/producao/confirmar?id=3')===false,'Confirmado pendente não exibe confirmação');
    $check(strpos($html,'/consumo/producao/reanalisar?id=3')!==false,'Pendência tem ação distinta de reanálise');
    $check(strpos($html,'/consumo/producao/anular?id=3')!==false&&strpos($html,'aria-describedby="motivo-ajuda"')!==false,'Anulação preservada com orientação acessível');
    $freshConfirm=$parse($html,'anular')+['confirmar'=>'1'];
    $check($request('/consumo/producao/confirmar?id=3','gestor',$freshConfirm)[0]===409,'Confirmação pendente atualizada não repete decisão');
    $reanalyze=$parse($html,'reanalisar')+['confirmar'=>'1'];
    foreach(['supervisor','auditor','operador'] as $profile)$check($request('/consumo/producao/reanalisar?id=3',$profile,$reanalyze)[0]===403,'Reanálise exige permissão '.$profile);
    $check($request('/consumo/producao/reanalisar?id=3','gestor',array_replace($reanalyze,['_csrf'=>'invalido']))[0]===403,'CSRF inválido na reanálise');
    $check($request('/consumo/producao/reanalisar?id=3','gestor',$freshConfirm)[0]===409,'Assinaturas das ações não intercambiáveis');
    $check($request('/consumo/producao/reanalisar?id=3','gestor',$reanalyze)[0]===303,'Reanálise explícita disponível');
    [$code,$html]=$request('/consumo','gestor');$check(strpos($html,'Últimos 200 registros, incluindo versões e propostas de correção.')!==false,'Espaço correto no texto da listagem');
    $check($request('/consumo/parametros/historico?id=1','supervisor')[0]===403,'Histórico restrito Supervisor');$check($request('/consumo/efetivo','auditor')[0]===403,'Auditor não grava');
    foreach(['/consumo/producao?id=99999','/consumo/producao?id=1%20OR%201=1'] as $url){[$code,$html]=$request($url);$check(in_array($code,[404,422],true)&&strpos($html,'SQLSTATE')===false,'ID inválido');}
    $url='/consumo/comparar?insumo_id=1&fonte=INFORMADO_DIRETO&data_inicio=2026-11-20&data_fim=2026-11-20';$check($request($url,'supervisor')[0]===200,'Consulta escopo CONSUMO');$check($request($url.'&campo_desconhecido=1')[0]===422,'Whitelist de filtros');
    [$code,$html]=$request('/consumo/parametros?id=1');$check(strpos($html,'<option disabled>Por dia')!==false&&strpos($html,'<option disabled>Por evento')!==false,'DIA/EVENTO indisponíveis');$pinput=$parse($html)+['modelo'=>'D','fator'=>'1','unidade_fator'=>'TST/lote','base_quantidade_fixa'=>'DIA','vigencia_inicio'=>'2026-11-21','motivo_alteracao'=>'Tentativa sintética bloqueada','confirmar'=>'1'];$check($request('/consumo/parametros?id=1','admin',$pinput)[0]===422,'Backend bloqueia DIA');
    $fixturePdo=new PDO('sqlite:'.$dir.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $parameterSnapshot=static function()use($fixturePdo):array{$data=[];foreach(['parametro_consumo','parametro_consumo_faixa','calculo_consumo','registro_producao','movimentacao'] as $table)$data[$table]=$fixturePdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();$data['auditoria']=$fixturePdo->query("SELECT * FROM auditoria WHERE entidade='parametro_consumo' ORDER BY id")->fetchAll();return $data;};
    $range=static fn(string $min,string $max,string $factor):array=>['min'=>$min,'max'=>$max,'fator'=>$factor];
    foreach([
        [$range('0.00','2.00','0.01'),$range('2.50','3.00','0.02'),$range('3.00','','0.03')],
        [$range('0','1','0.01'),$range('1','2','0.01'),$range('2.5','3','0.02'),$range('3','','0.03')]
    ] as $ranges){
        [$code,$html]=$request('/consumo/parametros?id=1');$input=$parse($html)+['modelo'=>'C','fator'=>'','unidade_fator'=>'TST/ave','base_quantidade_fixa'=>'','vigencia_inicio'=>'2026-11-23','motivo_alteracao'=>'Lacuna sintética <script>window.rf033Xss=1</script>','faixas'=>$ranges,'confirmar'=>'1'];$before=$parameterSnapshot();
        [$code,$html]=$request('/consumo/parametros?id=1','admin',$input);
        $check($code===422,'POST direto com lacuna rejeitado');
        $d=new DOMDocument();$previous=libxml_use_internal_errors(true);$d->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($previous);$x=new DOMXPath($d);
        $check($x->query('//form//input[@name="faixas[0][max]" and @value="'.$ranges[0]['max'].'"]')->length===1&&$x->query('//form//input[@name="faixas[1][min]" and @value="'.$ranges[1]['min'].'"]')->length===1,'Erro preserva limites enviados no formulário');
        $check($x->query('//select[@name="modelo"]/option[@value="C" and @selected]')->length===1&&$x->query('//*[@data-m5-range]')->length===count($ranges),'Modelo e quantidade de faixas preservados');
        $check($x->query('//*[@role="alert" and contains(.,"lacuna")]')->length===1,'Mensagem de lacuna junto ao formulário');
        $check($x->query('//input[@name="unidade_fator" and @value="TST/ave"]')->length===1&&$x->query('//input[@name="vigencia_inicio" and @value="2026-11-23"]')->length===1&&$x->query('//input[@name="faixas[0][fator]" and @value="0.01"]')->length===1,'Unidade,vigência e fator preservados');
        $check(strpos($html,'&lt;script&gt;window.rf033Xss=1&lt;/script&gt;')!==false&&strpos($html,'<script>window.rf033Xss=1</script>')===false,'Dados reapresentados com escape');
        $check($parameterSnapshot()===$before,'Lacuna não muda versão,vigência,faixas,auditoria de domínio ou estoque');
    }
    echo "M5 HTTP: $checks verificações aprovadas em PHP/SQLite TEMP, sem Apache ou MariaDB principal.\n";
}catch(Throwable $e){fwrite(STDERR,'M5 HTTP FALHA: '.$e->getMessage()."\n");if(is_file($dir.'/server.err'))foreach(file($dir.'/server.err') as $line)if(preg_match('/COGRAN M4: falha interna|PHP (Fatal|Warning|Parse)|Error:/',$line))fwrite(STDERR,$line);$failed=1;}
finally{unset($parameterSnapshot,$fixturePdo);if(is_resource($process)){proc_terminate($process);proc_close($process);}if($dir!==null&&is_dir($dir)){if(strcasecmp(dirname($dir),(string)realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m5-http-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('Limpeza fora do TEMP exclusivo.');foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('Arquivo TEMP inesperado.');unlink($file);}rmdir($dir);}}
exit($failed);
