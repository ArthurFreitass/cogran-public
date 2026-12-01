<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m7.php';
function memoriaM8(): array
{
    [$p,$password,$policy]=memoriaM7();m7Populate($p,$policy,true);
    $p->sqliteCreateFunction('CONCAT',static fn(...$v)=>in_array(null,$v,true)?null:implode('',$v));
    $p->exec("INSERT INTO permissao VALUES(80,'visualizar_relatorios');INSERT INTO cargo_permissao SELECT id,80,CASE WHEN id=6 THEN 'CONSUMO' ELSE NULL END FROM cargo WHERE id IN(1,4,6,7);");
    // Espelha somente na fixture os direitos efetivamente lidos na matriz principal.
    $p->exec("INSERT OR REPLACE INTO cargo_permissao SELECT c.id,p.id,CASE WHEN c.id=4 AND p.codigo='consultar_trilha_auditoria' THEN 'PARAMETROS' ELSE NULL END FROM cargo c CROSS JOIN permissao p WHERE c.id IN(1,4,7) AND p.codigo IN('consultar_historico_movimentacoes','consultar_trilha_auditoria');");
    return [$p,$password,$policy];
}
