<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m3_saidas.php';
function memoriaM3Integrado(): array
{
    [$p,$password,$policy]=memoriaSaidas();
    // Colunas existentes no MariaDB, ausentes somente na fixture antiga simplificada.
    $p->exec('DROP TRIGGER m3_update; ALTER TABLE movimentacao ADD COLUMN importacao_id INTEGER; ALTER TABLE movimentacao ADD COLUMN calculo_consumo_id INTEGER; ALTER TABLE movimentacao ADD COLUMN solicitacao_ajuste_id INTEGER;');
    $same=[];foreach($p->query('PRAGMA table_info(movimentacao)')->fetchAll() as $c)if($c['name']!=='situacao')$same[]='NEW.'.$c['name'].' IS OLD.'.$c['name'];
    $p->exec("CREATE TRIGGER m3_update BEFORE UPDATE ON movimentacao WHEN NOT(OLD.situacao='CONFIRMADA' AND NEW.situacao='ESTORNADA' AND ".implode(' AND ',$same).") BEGIN SELECT RAISE(ABORT,'Movimento imutavel'); END;");
    $p->exec("INSERT INTO permissao VALUES(12,'registrar_perdas'),(13,'registrar_devolucoes'),(14,'configurar_parametros_consumo'),(15,'consultar_consumo'),(16,'estornar_movimentacao');
        INSERT INTO cargo_permissao VALUES(1,12,NULL),(1,13,NULL),(1,14,NULL),(1,15,NULL),(1,16,NULL);
        INSERT INTO tipo_movimentacao VALUES(6,'AJUSTE',1,'VARIAVEL');");
    return [$p,$password,$policy];
}
function movimentoComplementarInput($s,string $kind,string $key,array $change=[],?int $origin=null): array
{
    $f=$s->form(1,$kind,1,$origin,$key);
    return array_replace(['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>'1','origem_id'=>$origin===null?'':(string)$origin,'quantidade'=>'2.50','ocorrencia'=>'2026-11-19T14:00','justificativa'=>'Ensaio fictício isolado','documento'=>'','motivo_movimentacao_id'=>$kind==='PERDA'?'3':''],$change);
}
