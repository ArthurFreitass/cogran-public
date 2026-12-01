<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m2_parte2.php';
use Cogran\Services\InsumoConsultaService;
ensaioM2Parte2('RF009 consulta',static function($check,$reject):void{
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoConsultaService($p,$policy);
    $r=$s->search(1,[]);$check($r['total']===1&&count($r['items'])===1,'Listagem');
    $d=$s->detail(1,1);$check((string)$d['item']['saldo']==='12.5','Saldo derivado');$check($d['item']['custo_unitario']==='10.0000'&&$d['item']['valor_estoque']['value']==='125.0000','Custo e valor permitidos');
    $check($d['item']['parametros']['estoque_minimo']==='5.0000'&&$d['item']['parametros']['dias_seguranca']===15,'Parâmetros vigentes');
    $check($d['item']['situacao']['nivel']==='INDEFINIDO'&&$d['item']['consumo_liquido']===null,'Entrada não inventa consumo zero');
    foreach([['codigo'=>'LADO-1'],['nome'=>'fict'],['categoria_id'=>'1'],['ativo'=>'1'],['nivel'=>'INDEFINIDO']] as $f)$check($s->search(1,$f)['total']===1,'Filtro positivo');
    foreach([['codigo'=>'%'],['nome'=>"' OR 1=1 --"],['categoria_id'=>'2'],['ativo'=>'0'],['nivel'=>'NORMAL']] as $f)$check($s->search(1,$f)['total']===0,'Filtro vazio/literal');
    foreach([['ordenar'=>'nome;DROP TABLE insumo'],['direcao'=>'ASC; SELECT'],['nivel'=>'falso'],['pagina'=>'0'],['ativo'=>[]],['categoria_id'=>'-1']] as $f)$reject(static fn()=>$s->search(1,$f),InvalidArgumentException::class,'Filtro adulterado');
    $p->falharSql='insumo_custo';$safe=$s->detail(2,1);$list=$s->search(2,[]);$p->falharSql=null;
    $check(!$safe['money']&&!$list['money'],'Consulta sem acesso monetário');
    $check(strpos(json_encode([$safe,$list]),'custo_unitario')===false&&strpos(json_encode([$safe,$list]),'valor_estoque')===false&&strpos(json_encode([$safe,$list]),'historico_custos')===false,'Payload sem dinheiro e sem SELECT de custo');
    $check($safe['recent']===[]&&$safe['canHistory'],'Histórico PROPRIAS não revela movimentação alheia');
    movimentoM2($p,1,'1.0000',1,null,null,1,2);$check(count($s->detail(2,1)['recent'])===1,'Histórico próprio');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=2 AND permissao_id=10');$check(!$s->detail(2,1)['canHistory'],'Sem permissão de histórico');
    $reject(static fn()=>$s->detail(1,999),OutOfBoundsException::class,'Detalhe inexistente');
    $p->exec("UPDATE cargo_permissao SET escopo='REDUZIDO' WHERE cargo_id=2 AND permissao_id=7");$reject(static fn()=>$s->search(2,[]),DomainException::class,'Escopo de consulta inexistente negado');
    for($i=2;$i<=26;$i++)$p->prepare("INSERT INTO insumo VALUES(?,?,?,NULL,2,1,1,NULL,'2026-01-01')")->execute([$i,sprintf('COD-%02d',$i),sprintf('Material %02d',$i)]);
    $a=$s->search(1,['ordenar'=>'codigo','direcao'=>'ASC']);$b=$s->search(1,['ordenar'=>'codigo','direcao'=>'ASC','pagina'=>'2']);
    $check($a['total']===26&&count($a['items'])===20&&count($b['items'])===6&&$b['pages']===2,'Paginação de 26 registros');
    $check(count(array_intersect(array_column($a['items'],'id'),array_column($b['items'],'id')))===0,'Paginação sem repetição');
    $check($s->search(1,['pagina'=>'999'])['page']===2,'Página fora do limite');
    $zero=$s->search(1,['nivel'=>'ZERADO']);$check($zero['total']===25&&count($zero['items'])===20,'Filtro por nível com paginação');
    foreach(['nome','codigo','categoria','ativo','criado_em'] as $field)$check($s->search(1,['ordenar'=>$field,'direcao'=>'DESC'])['total']===26,'Ordenação whitelist');
    $p->exec('UPDATE categoria SET ativo=0 WHERE id=2');$r=$s->search(1,['categoria_id'=>'2']);$check($r['total']===25&&count($r['categories'])===2,'Categoria inativa continua disponível na consulta histórica');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=7');$reject(static fn()=>$s->detail(1,1),DomainException::class,'RBAC detalhe');
});
