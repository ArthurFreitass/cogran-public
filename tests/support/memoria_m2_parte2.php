<?php
declare(strict_types=1);
// Exclusivo SQLite em memória: nenhuma conexão/configuração MariaDB é carregada.
require_once __DIR__.'/memoria_m2.php';

function memoriaM2Parte2(): array
{
    [$p,$password,$policy]=memoriaM2();
    $p->exec("ALTER TABLE movimentacao ADD COLUMN movimentacao_referencia_id INTEGER REFERENCES movimentacao(id);
        ALTER TABLE solicitacao_ajuste ADD COLUMN insumo_id INTEGER REFERENCES insumo(id);
        CREATE TABLE parametro_global(id INTEGER PRIMARY KEY,chave TEXT,valor TEXT,vigencia_inicio TEXT,vigencia_fim TEXT,motivo TEXT,usuario_id INTEGER);
        INSERT INTO permissao VALUES(7,'consultar_insumos'),(8,'visualizar_valores_monetarios'),(9,'configurar_reposicao'),(10,'consultar_historico_movimentacoes');
        INSERT INTO cargo_permissao VALUES(1,7,NULL),(1,8,NULL),(1,9,NULL),(1,10,NULL),(2,7,NULL),(2,10,'PROPRIAS');
        INSERT INTO usuario(id,nome,login,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(2,'Consulta fictícia','consulta-fixture',2,1,0,'2026-01-01');
        INSERT INTO categoria VALUES(1,'Categoria fictícia','Somente teste isolado',1),(2,'Outra categoria',NULL,1);
        INSERT INTO unidade_medida VALUES(1,'TST','Unidade fictícia',2,1),(2,'UND','Unidade inteira fictícia',0,1);
        INSERT INTO tipo_movimentacao VALUES(2,'CONSUMO',1,'NEGATIVO'),(3,'DEVOLUCAO',1,'POSITIVO');");
    $past=gmdate('Y-m-d',time()-30*86400);
    $p->prepare("INSERT INTO insumo VALUES(1,'ISOLADO-1','Material fictício','Descrição de teste',1,1,1,NULL,?)")->execute([$past.' 00:00:00']);
    $p->prepare("INSERT INTO insumo_custo VALUES(1,1,'10.0000',?,NULL,1)")->execute([$past]);
    $p->prepare("INSERT INTO insumo_parametro_reposicao VALUES(1,1,'5.0000',15,7,5,?,NULL,1)")->execute([$past]);
    movimentoM2($p,1,'12.5000',1,$past.' 00:00:00');
    return [$p,$password,$policy];
}

function movimentoM2(PDO $p,int $type,string $quantity,int $sign,?string $when=null,?int $reference=null,int $item=1,int $actor=1,string $state='CONFIRMADA',int $reversal=0): int
{
    $when=$when??gmdate('Y-m-d H:i:s');
    $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,custo_unitario,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior,movimentacao_referencia_id) VALUES(?,?,?,?,?,?,?,'10.0000','MANUAL',?,?,'0.0000','0.0000',?)")->execute([$item,$type,$quantity,$sign,$when,$when,$actor,$reversal,$state,$reference]);
    return (int)$p->lastInsertId();
}

function snapshotM2Parte2(PDO $p): array
{
    $out=[];foreach(['insumo','insumo_custo','insumo_parametro_reposicao','movimentacao','auditoria','usuario','cargo_permissao'] as $table)$out[$table]=$p->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll();return $out;
}

function ensaioM2Parte2(string $label,callable $suite): void
{
    $count=0;$check=static function(bool $ok,string $message)use(&$count):void{if(!$ok)throw new RuntimeException($message);$count++;};
    $reject=static function(callable $operation,string $class,string $message)use($check):void{$caught=null;try{$operation();}catch(Throwable $e){$caught=$e;}$check($caught instanceof $class,$message.' ('.($caught?get_class($caught):'sem exceção').')');};
    try{$suite($check,$reject);echo "$label: $count verificações aprovadas; SQLite isolado, sem MariaDB.\n";}
    catch(Throwable $e){fwrite(STDERR,"$label: FALHA ".get_class($e).': '.$e->getMessage()."\n");exit(1);}
}
