<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Services\{ModeloImportacao,PlanilhaService};
$process=null;$dir=null;$p=null;$checks=0;$failed=0;
try{
    $temp=realpath(sys_get_temp_dir());$dir=$temp.'/cogran-m6-http-'.bin2hex(random_bytes(16));if(file_exists($dir)||strcasecmp(dirname($dir),$temp)!==0)throw new RuntimeException('TEMP inválido.');mkdir($dir,0700);
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$address=stream_socket_get_name($socket,false);fclose($socket);$port=(int)substr($address,strrpos($address,':')+1);if(in_array($port,[80,443,3306],true))throw new RuntimeException('Porta protegida.');
    $env=getenv();$env['COGRAN_M6_FIXTURE_DB']=$dir.'/fixture.sqlite';$process=proc_open([PHP_BINARY,'-d','upload_max_filesize=6M','-d','post_max_size=7M','-S','127.0.0.1:'.$port,'tests/integration/http_m6_isolado.php'],[0=>['pipe','r'],1=>['file','NUL','a'],2=>['file',$dir.'/server.err','a']],$pipes,dirname(__DIR__,2),$env,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('Servidor isolado indisponível.');fclose($pipes[0]);
    $request=static function(string $path,string $profile='admin',?array $input=null)use($port):array{
        $c=curl_init('http://127.0.0.1:'.$port.$path);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>15,CURLOPT_COOKIE=>'m6_profile='.$profile]);if($input!==null)curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$input]);$raw=curl_exec($c);$size=(int)curl_getinfo($c,CURLINFO_HEADER_SIZE);$status=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);return [$status,substr((string)$raw,$size),substr((string)$raw,0,$size)];
    };
    $check=static function(bool $v,string $why)use(&$checks):void{if(!$v)throw new RuntimeException($why);$checks++;};
    $parse=static function(string $html,string $action):array{$d=new DOMDocument();$old=libxml_use_internal_errors(true);$d->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);$x=new DOMXPath($d);$out=[];foreach($x->query('//form[contains(@action,"'.$action.'")]//input[@type="hidden"]') as $f)$out[$f->getAttribute('name')]=$f->getAttribute('value');return $out;};
    for($i=0;$i<50;$i++){if($request('/__health_m6')[0]===200)break;usleep(100000);}
    $base='/cogran/public/arquivos';
    foreach(['admin','gestor','auditor','supervisor'] as $profile)$check($request($base,$profile)[0]===200,'Catálogo/navegação '.$profile);
    $check($request($base,'sem_sessao')[0]===303,'Autenticação obrigatória');$check($request($base,'operador')[0]===403,'Operador sem permissão');
    foreach(['/importar','/historico','/exportar?conjunto=ESTOQUE'] as $url){[$status,$html]=$request($base.$url);$check($status===200&&!str_contains($html,'SQLSTATE')&&!str_contains($html,'Fatal error'),'Renderiza '.$url);}
    $check($request($base.'/importar','supervisor')[0]===403&&$request($base.'/historico','supervisor')[0]===403,'Supervisor sem importação/histórico');
    $check($request($base.'/historico','auditor')[0]===200,'Auditor consulta histórico');
    $limits=require dirname(__DIR__,2).'/config/importacoes.php';$sheet=new PlanilhaService($limits);
    foreach(ModeloImportacao::catalog() as $type=>$model)foreach(['CSV','XLSX'] as $format){[$status,$bytes,$headers]=$request($base.'/modelo?tipo='.$type.'&formato='.$format);$path=$dir.'/modelo.'.strtolower($format);file_put_contents($path,$bytes);$check($status===200&&str_contains($headers,'attachment; filename='),'Download protegido '.$type.'/'.$format);$check($sheet->read($path,$format)===[$model['colunas'],$model['exemplo']],'Modelo compatível '.$type.'/'.$format);}
    $check($request($base.'/modelo?tipo=MOVIMENTACAO&formato=CSV','auditor')[0]===403,'Auditor não baixa modelo sem importar');
    $p=new PDO('sqlite:'.$dir.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$code=$p->query('SELECT codigo FROM insumo WHERE id=1')->fetchColumn();
    $now=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i');$row=['tecnico-v1',$code,'ENTRADA','1.00',$now,'HTTP-M6-ENTRADA','','','','',''];$upload=$dir.'/upload.csv';file_put_contents($upload,$sheet->write('CSV',['Dados'=>[ModeloImportacao::get('MOVIMENTACAO')['colunas'],$row]]));
    $input=['_csrf'=>str_repeat('6',64),'tipo'=>'MOVIMENTACAO','arquivo'=>new CURLFile($upload,'text/csv','<img src=x onerror=alert(1)>.csv')];$book=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
    $check($request($base.'/importar','admin',array_replace($input,['_csrf'=>'invalido']))[0]===403,'CSRF inválido no upload');
    $check($request($base.'/importar','admin',$input)[0]===303,'Upload multipart gera prévia');[$status,$html]=$request($base.'/previa');$confirm=$parse($html,'/confirmar')+['confirmar'=>'1'];
    $check($status===200&&isset($confirm['ticket'])&&str_contains($html,'&lt;img')&&!str_contains($html,'<img src=x'),'Prévia escapada e confirmação explícita');
    $check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$book,'Prévia HTTP sem escrita operacional');
    $check($request($base.'/confirmar','admin',array_replace($confirm,['_csrf'=>'ruim']))[0]===403,'CSRF inválido na confirmação');
    $check($request($base.'/confirmar','gestor',$confirm)[0]===422,'Ticket vinculado ao usuário');
    [$status,,$headers]=$request($base.'/confirmar','admin',$confirm);$check($status===303&&preg_match('/Location: .*\/detalhes\?id=(\d+)/i',$headers,$m)===1,'Confirmação HTTP com redirecionamento');$id=(int)$m[1];
    $check((int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE importacao_id='.$id)->fetchColumn()===1,'HTTP registra exatamente uma entrada');
    $check($request($base.'/confirmar','admin',$confirm)[0]===303&&(int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE importacao_id='.$id)->fetchColumn()===1,'Reenvio HTTP não duplica');
    $check($request($base.'/detalhes?id='.$id,'auditor')[0]===200,'Auditor abre tentativa sem operar');[$status,$bytes]=$request($base.'/erros?id='.$id,'auditor');$check($status===200&&str_contains($bytes,'severidade'),'Relatório CSV de erros');
    $export=['_csrf'=>str_repeat('6',64),'conjunto'=>'ESTOQUE','formato'=>'CSV','codigo'=>$code];[$status,$bytes,$headers]=$request($base.'/exportar','auditor',$export);
    $check($status===200&&str_contains($bytes,"'=EXEMPLO SINTÉTICO"),'Injeção de fórmula neutralizada na exportação');$check(!str_contains($bytes,'custo_unitario')&&!str_contains($bytes,'valor_estoque'),'Omissão monetária no servidor');
    $check($request($base.'/exportar','supervisor',$export)[0]===403,'Escopo CONSUMO não exporta estoque');
    $check($request($base.'/exportar','admin',array_replace($export,['_csrf'=>'ruim']))[0]===403,'CSRF na exportação');
    [$status,$bytes]=$request($base.'/exportar','admin',array_replace($export,['formato'=>'XLSX']));file_put_contents($dir.'/export.xlsx',$bytes);$check($status===200&&$sheet->read($dir.'/export.xlsx','XLSX')[1][0]===$code,'XLSX HTTP íntegro e filtrado');
    $check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='DADOS_EXPORTADOS'")->fetchColumn()===2,'Exportações autorizadas auditadas');
    $check($p->query('SELECT COUNT(*) FROM importacao')->fetchColumn()==='1'||(int)$p->query('SELECT COUNT(*) FROM importacao')->fetchColumn()===1,'Nenhuma importação extra por tentativas inválidas');
    $bad=$input;$bad['arquivo']=new CURLFile($upload,'application/octet-stream','arquivo.xls');$check($request($base.'/importar','admin',$bad)[0]===422,'Extensão XLS recusada');[$status,$html]=$request($base.'/historico','auditor');$check($status===200&&str_contains($html,'Uploads recusados antes da leitura')&&str_contains($html,'arquivo.xls'),'Auditor vê a recusa sem hash falso ou formato inventado');
    echo "M6 HTTP/SQLite: $checks verificações aprovadas; uploads, modelos, CSRF, RBAC, histórico e exportação.\n";
}catch(Throwable $e){$failed=1;fwrite(STDERR,'M6 HTTP FALHA: '.get_class($e).': '.$e->getMessage()."\n");}
finally{if(is_resource($process)){if(proc_get_status($process)['running'])proc_terminate($process);proc_close($process);}$p=null;if($dir&&is_dir($dir)){if(strcasecmp(dirname($dir),realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m6-http-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('Limpeza fora do TEMP.');$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as $entry){if($entry->isLink())throw new RuntimeException('Vínculo inesperado no TEMP.');$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}unset($iterator);rmdir($dir);}}
exit($failed);
