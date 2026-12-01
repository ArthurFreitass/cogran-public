<?php
declare(strict_types=1);
// Exclusivo SQLite em memória; não importa configuração MariaDB.
require_once __DIR__.'/memoria_m2_parte2.php';
function memoriaM3(): array
{
    [$p,$password,$policy]=memoriaM2Parte2();
    $p->exec("ALTER TABLE movimentacao ADD COLUMN documento_referencia TEXT COLLATE COGRAN_CI;
        ALTER TABLE movimentacao ADD COLUMN fornecedor TEXT;
        UPDATE movimentacao SET saldo_posterior='12.5000' WHERE id=1;
        CREATE TRIGGER m3_duplicada BEFORE INSERT ON movimentacao
        WHEN NEW.eh_estorno=0 AND NEW.tipo_movimentacao_id=1 AND NEW.documento_referencia IS NOT NULL
          AND EXISTS(SELECT 1 FROM movimentacao WHERE insumo_id=NEW.insumo_id AND tipo_movimentacao_id=1 AND documento_referencia=NEW.documento_referencia AND situacao='CONFIRMADA' AND eh_estorno=0)
        BEGIN SELECT RAISE(ABORT,'Entrada duplicada para insumo e documento'); END;
        CREATE TRIGGER m3_delete BEFORE DELETE ON movimentacao BEGIN SELECT RAISE(ABORT,'Movimento imutavel'); END;");
    $columns=$p->query('PRAGMA table_info(movimentacao)')->fetchAll();$same=[];
    foreach($columns as $column)if($column['name']!=='situacao')$same[]='NEW.'.$column['name'].' IS OLD.'.$column['name'];
    $p->exec("CREATE TRIGGER m3_update BEFORE UPDATE ON movimentacao WHEN NOT(OLD.situacao='CONFIRMADA' AND NEW.situacao='ESTORNADA' AND ".implode(' AND ',$same).") BEGIN SELECT RAISE(ABORT,'Movimento imutavel'); END;");
    return [$p,$password,$policy];
}
