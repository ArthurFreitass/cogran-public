<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m4.php';
/** Aproximação SQLite isolada. DDL, DECIMAL e locks exigem a suíte MariaDB separada. */
function memoriaM5(): array
{
    [$p,$password,$policy]=memoriaM4();
    $p->exec("INSERT INTO permissao VALUES(50,'confirmar_producao'),(51,'consultar_trilha_auditoria');
    INSERT INTO cargo_permissao VALUES(1,35,NULL),(1,50,NULL),(1,51,NULL),(4,35,NULL),(4,50,NULL),(4,14,NULL),(4,15,NULL),(4,51,'PARAMETROS'),(6,15,'CONSUMO'),(7,15,NULL),(7,51,'PARAMETROS');
    CREATE TABLE lote_producao(id INTEGER PRIMARY KEY AUTOINCREMENT,identificacao TEXT UNIQUE,criado_em TEXT);
    CREATE TABLE registro_producao(id INTEGER PRIMARY KEY AUTOINCREMENT,lote_producao_id INTEGER REFERENCES lote_producao(id),versao INTEGER,situacao TEXT DEFAULT 'REGISTRADO',data_processamento TEXT,quantidade_aves INTEGER,peso_medio TEXT,base_peso TEXT,peso_total TEXT,informacoes_adicionais TEXT,registrado_por_id INTEGER REFERENCES usuario(id),registrado_em TEXT,confirmado_por_id INTEGER REFERENCES usuario(id),confirmado_em TEXT,justificativa_anulacao TEXT,registro_anterior_id INTEGER REFERENCES registro_producao(id),motivo_correcao TEXT,politica_snapshot TEXT,pendencias_calculo TEXT,UNIQUE(lote_producao_id,versao));
    CREATE TABLE modelo_consumo(id INTEGER PRIMARY KEY,codigo TEXT UNIQUE,ativo INTEGER);
    INSERT INTO modelo_consumo VALUES(1,'A',1),(2,'B',1),(3,'C',1),(4,'D',1);
    CREATE TABLE parametro_consumo(id INTEGER PRIMARY KEY AUTOINCREMENT,insumo_id INTEGER REFERENCES insumo(id),modelo_consumo_id INTEGER REFERENCES modelo_consumo(id),fator TEXT,unidade_fator TEXT,base_quantidade_fixa TEXT,vigencia_inicio TEXT,vigencia_fim TEXT,motivo_alteracao TEXT,criado_por_id INTEGER REFERENCES usuario(id),criado_em TEXT,UNIQUE(insumo_id,vigencia_inicio));
    CREATE TABLE parametro_consumo_faixa(id INTEGER PRIMARY KEY AUTOINCREMENT,parametro_consumo_id INTEGER REFERENCES parametro_consumo(id),peso_medio_min TEXT,peso_medio_max TEXT,fator TEXT);
    CREATE TABLE calculo_consumo(id INTEGER PRIMARY KEY AUTOINCREMENT,registro_producao_id INTEGER REFERENCES registro_producao(id),insumo_id INTEGER REFERENCES insumo(id),parametro_consumo_id INTEGER REFERENCES parametro_consumo(id),versao INTEGER,calculo_anterior_id INTEGER REFERENCES calculo_consumo(id),resultado TEXT,situacao TEXT,data_hora_calculo TEXT,fotografia TEXT,UNIQUE(registro_producao_id,insumo_id,versao));
    CREATE TABLE consumo_efetivo(id INTEGER PRIMARY KEY AUTOINCREMENT,insumo_id INTEGER REFERENCES insumo(id),fonte TEXT,periodo_inicio TEXT,periodo_fim TEXT,lote_producao_id INTEGER REFERENCES lote_producao(id),quantidade TEXT,inventario_inicial_id INTEGER REFERENCES inventario(id),inventario_final_id INTEGER REFERENCES inventario(id),importacao_id INTEGER,usuario_id INTEGER REFERENCES usuario(id),data_hora_registro TEXT,fotografia TEXT);
    CREATE UNIQUE INDEX m5_movimento_calculo ON movimentacao(calculo_consumo_id);");
    return [$p,$password,$policy];
}
function m5ProductionInput($s,int $actor,string $key,array $changes=[]): array
{
    return array_replace(['_versao'=>$s->form($actor,$key)['version'],'identificacao'=>'LOTE-SINTETICO-1','data_processamento'=>'2026-11-20','quantidade_aves'=>'10','peso_medio'=>'1.500','base_peso'=>'PROCESSADO','peso_total'=>'15.000','observacao'=>'Dados sintéticos','tolerancia_peso_percentual'=>'0'],$changes);
}
function m5ParameterInput($s,int $actor,int $item,string $key,array $changes=[]): array
{
    return array_replace(['_versao'=>$s->form($actor,$item,$key)['version'],'modelo'=>'A','fator'=>'0.150000','unidade_fator'=>'TST/ave (sintético)','base_quantidade_fixa'=>'','vigencia_inicio'=>'2026-01-01','motivo_alteracao'=>'Teste sintético','faixas'=>[],'confirmar'=>'1'],$changes);
}
