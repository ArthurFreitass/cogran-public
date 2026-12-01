<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m6.php';
function memoriaM7(): array
{
    [$p,$password,$policy]=memoriaM6();
    $p->exec("CREATE TABLE IF NOT EXISTS parametro_global(id INTEGER PRIMARY KEY AUTOINCREMENT,chave TEXT,valor TEXT,vigencia_inicio TEXT,vigencia_fim TEXT,motivo TEXT,usuario_id INTEGER REFERENCES usuario(id),UNIQUE(chave,vigencia_inicio));
    CREATE TABLE alerta(id INTEGER PRIMARY KEY AUTOINCREMENT,tipo TEXT,situacao TEXT DEFAULT 'ATIVO',data_hora_inicio TEXT,reconhecido_por_id INTEGER REFERENCES usuario(id),data_hora_reconhecimento TEXT,data_hora_encerramento TEXT,insumo_id INTEGER REFERENCES insumo(id),inventario_id INTEGER REFERENCES inventario(id),divergencia_id INTEGER REFERENCES divergencia(id),solicitacao_ajuste_id INTEGER REFERENCES solicitacao_ajuste(id),importacao_id INTEGER REFERENCES importacao(id),calculo_consumo_id INTEGER REFERENCES calculo_consumo(id),registro_producao_id INTEGER REFERENCES registro_producao(id),fotografia TEXT,
    chave_ativa TEXT GENERATED ALWAYS AS(CASE WHEN situacao IN ('ATIVO','RECONHECIDO') THEN tipo||':'||COALESCE('I'||insumo_id,'V'||inventario_id,'D'||divergencia_id,'A'||solicitacao_ajuste_id,'F'||importacao_id,'C'||calculo_consumo_id,'P'||registro_producao_id,'GLOBAL') ELSE NULL END) STORED);
    CREATE UNIQUE INDEX uk_m7_alerta_ativo ON alerta(chave_ativa);
    INSERT OR IGNORE INTO permissao VALUES(70,'visualizar_dashboard'),(71,'visualizar_valores_monetarios'),(72,'configurar_reposicao');
    INSERT OR REPLACE INTO cargo_permissao SELECT c.id,p.id,CASE WHEN p.codigo='visualizar_dashboard' AND c.id=5 THEN 'REDUZIDO' WHEN p.codigo='visualizar_dashboard' AND c.id=6 THEN 'CONSUMO' ELSE NULL END FROM cargo c CROSS JOIN permissao p WHERE (c.id IN(1,4) AND p.codigo IN('visualizar_dashboard','visualizar_valores_monetarios','configurar_reposicao')) OR (c.id IN(5,6) AND p.codigo='visualizar_dashboard') OR (c.id=7 AND p.codigo IN('visualizar_dashboard','visualizar_valores_monetarios'));
    UPDATE cargo SET nome='Gestor de PCP' WHERE id=4;
    UPDATE insumo SET criado_em='2025-01-01 00:00:00';");
    return [$p,$password,$policy];
}
/** Dados exclusivamente sintéticos para revisão visual e testes de integração. */
function m7Populate(PDO $p,array $policy,bool $varied=false): void
{
    if($p->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite')throw new RuntimeException('Fixture exclusiva SQLite.');
    $now=gmdate('Y-m-d H:i:s');$old=gmdate('Y-m-d H:i:s',time()-40*86400);
    $p->exec("UPDATE unidade_medida SET sigla='kg',nome='Quilograma' WHERE id=1;UPDATE unidade_medida SET sigla='L',nome='Litro',ativo=1 WHERE id=2;UPDATE categoria SET nome='Embalagens' WHERE id=1;UPDATE insumo SET codigo='EMB-001',nome='Filme para embalagem';UPDATE insumo_custo SET custo_unitario='12.5000',vigencia_inicio='2025-01-01';UPDATE insumo_parametro_reposicao SET estoque_minimo='500.0000',dias_seguranca=7,prazo_reposicao_dias=15,janela_analise_dias=30,vigencia_inicio='2025-01-01';");
    $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior) VALUES(1,1,'5987.5000',1,?,?,1,'MANUAL',0,'CONFIRMADA','12.5000','6000.0000')")->execute([$old,$now]);
    $items=[[1,'EMB-001','Filme para embalagem',1,'6000',100],[2,'EMB-002','Sacos para acondicionamento',1,'5000',60],[3,'HIG-003','Solução de higienização',2,'500',10],[4,'HIG-004','Material de sanitização',1,'300',10],[5,'EMB-005','Etiquetas de identificação',1,'1500',0]];
    foreach($items as [$id,$code,$name,$unit,$initial,$daily]){
        if($id!==1){$p->prepare("INSERT INTO insumo(id,codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES(?,?,?,1,?,1,'2025-01-01')")->execute([$id,$code,$name,$unit]);
            $p->prepare("INSERT INTO insumo_custo(insumo_id,custo_unitario,vigencia_inicio,usuario_id) VALUES(?,'12.5000','2025-01-01',1)")->execute([$id]);
            if($id!==5)$p->prepare("INSERT INTO insumo_parametro_reposicao(insumo_id,estoque_minimo,dias_seguranca,prazo_reposicao_dias,janela_analise_dias,vigencia_inicio,usuario_id) VALUES(?,'250.0000',7,15,30,'2025-01-01',1)")->execute([$id]);
            $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior) VALUES(?,1,?,1,?,?,1,'MANUAL',0,'CONFIRMADA','0',?)")->execute([$id,$initial,$old,$old,$initial]);
        }
        $balance=$initial;for($day=29;$day>=0&&$daily;$day--){$time=gmdate('Y-m-d H:i:s',time()-$day*86400-60);$quantity=$varied?\Cogran\Services\DecimalConsumo::product((string)$daily,['0.80','0.95','1.10','1.05','0.90','1.20'][$day%6],2):(string)$daily;$after=\Cogran\Services\SaldoEstoqueService::after($balance,$quantity,-1);
            $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior) SELECT ?,id,?,-1,?,?,1,'MANUAL',0,'CONFIRMADA',?,? FROM tipo_movimentacao WHERE codigo='CONSUMO'")->execute([$id,$quantity,$time,$time,$balance,$after]);$balance=$after;}
    }
    $a=new \Cogran\Services\AlertaService($p,$policy);$a->evaluate(1);$ids=$p->query("SELECT id FROM alerta WHERE situacao='ATIVO' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);if($ids)$a->recognize(1,(int)$ids[0]);
}
