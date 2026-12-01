<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../support/memoria_m8.php';
use Cogran\Services\{ParametroGlobalService,ParametroGlobalRuntime,ParametroGlobalCatalogo,ConflitoEdicaoException,InsumoConsultaService,PoliticaSenha};
[$p,,$policy]=memoriaM8();$s=new ParametroGlobalService($p,$policy);$key=bin2hex(random_bytes(32));$n=0;
$check=static function(bool $v,string $why)use(&$n):void{if(!$v)throw new RuntimeException($why);$n++;};
$reject=static function(callable $f,string $class)use($check):void{try{$f();}catch(Throwable $e){$check($e instanceof $class,'Esperado '.$class.', recebido '.get_class($e));return;}throw new RuntimeException('Entrada indevida aceita.');};
$check(count($s->listing(1)['catalog'])===12,'Doze parâmetros previstos sem chaves arbitrárias');
$pending=$s->form(1,'inatividade_segundos',$key);$check(!$pending['canEdit'],'Prazo bloqueado antes da migração');$reject(fn()=>$s->save(1,'inatividade_segundos',['_versao'=>$pending['version'],'valor'=>'600','motivo'=>'Sintético','confirmar'=>'1'],$key),RuntimeException::class);
$p->exec('ALTER TABLE sessao ADD COLUMN inatividade_segundos_inicio INTEGER CHECK(inatividade_segundos_inicio IS NULL OR inatividade_segundos_inicio BETWEEN 60 AND 43200)');
foreach([4,5,6,7] as $role){$actor=m4User($p,$role);$reject(fn()=>$s->listing($actor),DomainException::class);}
$form=$s->form(1,'dias_seguranca',$key);$input=['_versao'=>$form['version'],'valor'=>'9','motivo'=>'Cenário sintético M9','confirmar'=>'1'];$id=$s->save(1,'dias_seguranca',$input,$key)['id'];
$check(ParametroGlobalRuntime::values($p)['dias_seguranca']==='9','Configuração vigente sem cache');
$check(count($s->form(1,'dias_seguranca',$key)['rows'])===1,'Histórico com autoria e motivo');
$reject(fn()=>$s->save(1,'dias_seguranca',$input,$key),ConflitoEdicaoException::class);
$form=$s->form(1,'dias_seguranca',$key);$input['_versao']=$form['version'];$check(!$s->save(1,'dias_seguranca',$input,$key)['changed'],'Reenvio do valor atual sem nova versão');
foreach(['-1','1.5',[],str_repeat('9',90)] as $invalid)$reject(fn()=>ParametroGlobalCatalogo::value('dias_seguranca',$invalid),InvalidArgumentException::class);
$reject(fn()=>ParametroGlobalCatalogo::value('database_password','1'),InvalidArgumentException::class);
$reject(fn()=>ParametroGlobalCatalogo::value('tolerancia_divergencia_percentual','100,0001'),InvalidArgumentException::class);
$check(ParametroGlobalCatalogo::value('tolerancia_divergencia_percentual','0,1250')==='0.1250','Precisão percentual exata');
$reject(fn()=>ParametroGlobalCatalogo::value('senha_minima','9'),InvalidArgumentException::class);
$reject(fn()=>ParametroGlobalCatalogo::value('importacao_max_bytes','5242881'),InvalidArgumentException::class);
$p->prepare('UPDATE parametro_global SET vigencia_inicio=? WHERE id=?')->execute([gmdate('Y-m-d H:i:s',time()-10),$id]);
$form=$s->form(1,'dias_seguranca',$key);$input['_versao']=$form['version'];$input['valor']='12';$s->save(1,'dias_seguranca',$input,$key);$history=$s->form(1,'dias_seguranca',$key);
$check($history['total']===2&&$history['rows'][1]['valor']==='9'&&$history['rows'][1]['vigencia_fim']===$history['rows'][0]['vigencia_inicio'],'Versões semiabertas preservam valor anterior');
$check(ParametroGlobalRuntime::values($p,$history['rows'][0]['vigencia_inicio'])['dias_seguranca']==='12','Uma versão no instante exato da transição');
$p->exec('UPDATE insumo_parametro_reposicao SET dias_seguranca=NULL WHERE insumo_id=1');
$stock=(new InsumoConsultaService($p,$policy))->detail(1,1)['item'];$check($stock['parametros']['dias_seguranca']===12&&$stock['fontes']['dias_seguranca']==='global','Fallback global efetivo RF015');
$check($stock['situacao']['es']['value']==='1200.0000'&&$stock['situacao']['pp']['value']==='2700.0000','RF048: ES e PP seguem o global, sem fórmula nova');
$own=(new InsumoConsultaService($p,$policy))->detail(1,2)['item'];$check($own['parametros']['dias_seguranca']===7&&$own['fontes']['dias_seguranca']==='insumo','Valor próprio preservado');
$form=$s->form(1,'retroatividade_dias',$key);$bad=['_versao'=>$form['version'],'valor'=>'5','motivo'=>'Teste sintético','confirmar'=>'0'];$reject(fn()=>$s->save(1,'retroatividade_dias',$bad,$key),InvalidArgumentException::class);
$bad['confirmar']='1';$bad['extra']='1';$reject(fn()=>$s->save(1,'retroatividade_dias',$bad,$key),InvalidArgumentException::class);unset($bad['extra']);
$before=$p->query('SELECT * FROM parametro_global ORDER BY id')->fetchAll();$p->falharSql='INSERT INTO auditoria';try{$s->save(1,'retroatividade_dias',$bad,$key);throw new RuntimeException('Falha de auditoria ignorada.');}catch(PDOException $e){$check(true,'Falha de auditoria rejeitada');}finally{$p->falharSql=null;}
$check($p->query('SELECT * FROM parametro_global ORDER BY id')->fetchAll()===$before,'Rollback integral da configuração');
$p->prepare("INSERT INTO parametro_global(chave,valor,vigencia_inicio,motivo,usuario_id) VALUES('senha_minima','40',?,'Sintético',1)")->execute([gmdate('Y-m-d H:i:s',time()-2)]);
$effective=ParametroGlobalRuntime::auth($p,$policy);$check($effective['senha_minima']===40,'Política de senha aplicada');$check(strlen(PoliticaSenha::temporary($effective,[]))===40,'Geração provisória respeita mínimo configurado');
$past=gmdate('Y-m-d H:i:s',time()-20);$p->prepare("INSERT INTO parametro_global(chave,valor,vigencia_inicio,motivo,usuario_id) VALUES('inatividade_segundos','600',?,'Sintético',1)")->execute([gmdate('Y-m-d H:i:s',time()-5)]);
$check(ParametroGlobalRuntime::auth($p,$policy,$past)['inatividade_segundos']===1800&&ParametroGlobalRuntime::auth($p,$policy)['inatividade_segundos']===600,'Sessão anterior preserva prazo, novo login usa novo valor');
$check(ParametroGlobalRuntime::inventory($p,require dirname(__DIR__,2).'/config/inventarios.php')['tolerancia_modo']==='NENHUMA','Ausência de tolerância preserva salvaguarda M4');
$form=$s->form(1,'tolerancia_divergencia_percentual',$key);$s->save(1,'tolerancia_divergencia_percentual',['_versao'=>$form['version'],'valor'=>'2,5','motivo'=>'Percentual sintético M9','confirmar'=>'1'],$key);
$iv=new Cogran\Services\InventarioService($p,$policy);$inventory=$iv->open(1,m4OpenInput($iv,1,$key,['insumos'=>['1']]),$key);$photo=$p->query('SELECT politica_snapshot FROM inventario WHERE id='.$inventory)->fetchColumn();$snapshot=json_decode($photo,true);
$check($snapshot['tolerancia_modo']==='PERCENTUAL'&&$snapshot['tolerancia_percentual']==='2.5000','Novo inventário fotografa tolerância global explícita');
$p->exec("UPDATE parametro_global SET vigencia_inicio='2025-01-01 00:00:00' WHERE chave='tolerancia_divergencia_percentual'");$form=$s->form(1,'tolerancia_divergencia_percentual',$key);$s->save(1,'tolerancia_divergencia_percentual',['_versao'=>$form['version'],'valor'=>'3','motivo'=>'Outro percentual sintético','confirmar'=>'1'],$key);
$check($p->query('SELECT politica_snapshot FROM inventario WHERE id='.$inventory)->fetchColumn()===$photo,'Inventário existente não é reescrito');
$form=$s->form(1,'retroatividade_dias',$key);$s->save(1,'retroatividade_dias',['_versao'=>$form['version'],'valor'=>'5','motivo'=>'Limite sintético','confirmar'=>'1'],$key);$m3=new Cogran\Services\MovimentacaoService($p,$policy);$check($m3->form(1,1,$key)['movementPolicy']['retroatividade_dias']===5,'M3 usa limite vigente dentro da transação');
$form=$s->form(1,'importacao_max_bytes',$key);$s->save(1,'importacao_max_bytes',['_versao'=>$form['version'],'valor'=>'1024','motivo'=>'Limite sintético','confirmar'=>'1'],$key);$check(ParametroGlobalRuntime::imports($p,require dirname(__DIR__,2).'/config/importacoes.php')['max_bytes']===1024,'Limite M6 efetivo sem ampliar teto');
$p->exec("INSERT OR REPLACE INTO cargo_permissao SELECT 2,id,NULL FROM permissao WHERE codigo IN('gerenciar_usuarios','gerenciar_cargos_permissoes')");$reject(fn()=>$s->listing(m4User($p,2)),DomainException::class);
$dir=realpath(sys_get_temp_dir()).'/cogran-m9-limite-'.bin2hex(random_bytes(16));mkdir($dir,0700);
try{
    $limits=require dirname(__DIR__,2).'/config/importacoes.php';$store=new Cogran\Services\ArquivoImportacaoStore($dir,$limits);$import=new Cogran\Services\ImportacaoService($p,$policy,$store);$code=$p->query('SELECT codigo FROM insumo WHERE id=1')->fetchColumn();$local=(new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i');$csv=(new Cogran\Services\PlanilhaService($limits))->write('CSV',['Dados'=>[Cogran\Services\ModeloImportacao::get('MOVIMENTACAO')['colunas'],['tecnico-v1',$code,'ENTRADA','1,00',$local,'M9-LIMITE-SINTETICO','','','','','']]]);file_put_contents($dir.'/entrada.csv',$csv);
    $preview=$import->preview(1,'MOVIMENTACAO',$dir.'/entrada.csv','entrada.csv',$key);$check($preview['resultado']['erros']===[],'Prévia aceita pelo limite inicial');$book=$p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
    $p->exec("UPDATE parametro_global SET vigencia_inicio='2025-01-01 00:00:00' WHERE chave='importacao_max_bytes'");$form=$s->form(1,'importacao_max_bytes',$key);$s->save(1,'importacao_max_bytes',['_versao'=>$form['version'],'valor'=>'1','motivo'=>'Limite reduzido somente na fixture','confirmar'=>'1'],$key);
    $failure=$import->confirm(1,$preview['ticket'],$key,['confirmar'=>'1']);$check($import->detail(1,$failure)['importacao']['situacao']==='FALHA','Confirmação revalida limite dentro do lock');$check($p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll()===$book,'Redução do limite não gera movimento parcial');
}finally{if(strcasecmp(dirname($dir),realpath(sys_get_temp_dir()))!==0||!preg_match('/\Acogran-m9-limite-[a-f0-9]{32}\z/',basename($dir)))throw new RuntimeException('TEMP inesperado');foreach(glob($dir.'/*') as $file){if(is_link($file)||!is_file($file))throw new RuntimeException('TEMP inesperado');unlink($file);}rmdir($dir);}
echo 'RF048 M9: '.$n.' verificações aprovadas em SQLite isolado.'.PHP_EOL;
