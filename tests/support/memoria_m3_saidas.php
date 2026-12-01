<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m3.php';
function memoriaSaidas(): array
{
    [$p,$password,$policy]=memoriaM3();
    if($p->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite')throw new LogicException('Fixture exige SQLite em memória.');
    $p->exec("INSERT INTO permissao VALUES(11,'registrar_saidas');INSERT INTO cargo_permissao VALUES(1,11,NULL);
      INSERT INTO tipo_movimentacao VALUES(4,'SAIDA',1,'NEGATIVO'),(5,'PERDA',1,'NEGATIVO');
      INSERT INTO motivo_movimentacao VALUES(2,4,'Retirada fictícia de homologação',1),(3,5,'Perda fictícia',1),(4,4,'Motivo fictício inativo',0);");
    return [$p,$password,$policy];
}
function saldoFicticioSaidas(PDO $p,string $quantity): int
{
    if($p->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite')throw new LogicException('Somente SQLite.');
    $p->prepare("INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES('BASE-SAIDA','Base fictícia para saída',1,1,1,'2026-01-01')")->execute();$id=(int)$p->lastInsertId();
    $p->prepare("INSERT INTO insumo_parametro_reposicao(insumo_id,estoque_minimo,dias_seguranca,prazo_reposicao_dias,janela_analise_dias,vigencia_inicio,usuario_id) VALUES(?,'5.0000',4,7,14,'2026-01-01',1)")->execute([$id]);
    if($quantity!=='0.0000')$p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior) VALUES(?,1,?,1,'2026-01-01','2026-01-01',1,'MANUAL',0,'CONFIRMADA','0.0000',?)")->execute([$id,$quantity,$quantity]);
    return $id;
}
