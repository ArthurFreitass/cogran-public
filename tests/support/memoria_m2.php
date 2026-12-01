<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m1.php';

/** Aproximação explícita SQLite: não reproduz locks/decimal/collation MariaDB integralmente. */
function memoriaM2(): array
{
    [$pdo,$password,$policy]=memoriaM1();
    $pdo->sqliteCreateCollation('COGRAN_CI',static function(string $a,string $b):int{
        $normalize=static fn(string $s):string=>strtolower((string)iconv('UTF-8','ASCII//TRANSLIT//IGNORE',mb_strtolower(rtrim($s),'UTF-8')));
        return strcmp($normalize($a),$normalize($b));
    });
    $pdo->exec("INSERT INTO permissao VALUES(4,'gerenciar_categorias_unidades'),(5,'gerenciar_insumos'),(6,'registrar_entradas'); INSERT INTO cargo_permissao VALUES(1,4,NULL),(1,5,NULL),(1,6,NULL);
    CREATE TABLE categoria(id INTEGER PRIMARY KEY AUTOINCREMENT,nome TEXT NOT NULL COLLATE COGRAN_CI UNIQUE,descricao TEXT,ativo INTEGER NOT NULL DEFAULT 1);
    CREATE TABLE unidade_medida(id INTEGER PRIMARY KEY AUTOINCREMENT,sigla TEXT NOT NULL COLLATE COGRAN_CI UNIQUE,nome TEXT NOT NULL,casas_decimais INTEGER NOT NULL CHECK(casas_decimais BETWEEN 0 AND 4),ativo INTEGER NOT NULL DEFAULT 1);
    CREATE TABLE insumo(id INTEGER PRIMARY KEY AUTOINCREMENT,codigo TEXT NOT NULL COLLATE COGRAN_CI UNIQUE,nome TEXT NOT NULL,descricao TEXT,categoria_id INTEGER NOT NULL REFERENCES categoria(id),unidade_medida_id INTEGER NOT NULL REFERENCES unidade_medida(id),ativo INTEGER NOT NULL DEFAULT 1,motivo_desativacao TEXT,criado_em TEXT NOT NULL);
    CREATE TABLE insumo_custo(id INTEGER PRIMARY KEY AUTOINCREMENT,insumo_id INTEGER NOT NULL REFERENCES insumo(id),custo_unitario TEXT NOT NULL CHECK(CAST(custo_unitario AS NUMERIC)>=0),vigencia_inicio TEXT NOT NULL,vigencia_fim TEXT,usuario_id INTEGER NOT NULL REFERENCES usuario(id),UNIQUE(insumo_id,vigencia_inicio));
    CREATE TABLE insumo_parametro_reposicao(id INTEGER PRIMARY KEY AUTOINCREMENT,insumo_id INTEGER NOT NULL REFERENCES insumo(id),estoque_minimo TEXT,dias_seguranca INTEGER,prazo_reposicao_dias INTEGER,janela_analise_dias INTEGER,vigencia_inicio TEXT NOT NULL,vigencia_fim TEXT,usuario_id INTEGER NOT NULL REFERENCES usuario(id),UNIQUE(insumo_id,vigencia_inicio));
    CREATE TABLE tipo_movimentacao(id INTEGER PRIMARY KEY,codigo TEXT UNIQUE,ativo INTEGER,efeito_saldo TEXT);
    CREATE TABLE motivo_movimentacao(id INTEGER PRIMARY KEY,tipo_movimentacao_id INTEGER REFERENCES tipo_movimentacao(id),nome TEXT,ativo INTEGER);
    CREATE TABLE movimentacao(id INTEGER PRIMARY KEY AUTOINCREMENT,insumo_id INTEGER NOT NULL REFERENCES insumo(id),tipo_movimentacao_id INTEGER NOT NULL REFERENCES tipo_movimentacao(id),motivo_movimentacao_id INTEGER REFERENCES motivo_movimentacao(id),quantidade TEXT NOT NULL CHECK(CAST(quantidade AS NUMERIC)>0),sinal INTEGER NOT NULL CHECK(sinal IN(-1,1)),data_hora_ocorrencia TEXT NOT NULL,data_hora_registro TEXT NOT NULL,usuario_id INTEGER NOT NULL REFERENCES usuario(id),justificativa TEXT,custo_unitario TEXT,origem_registro TEXT NOT NULL,eh_estorno INTEGER NOT NULL,situacao TEXT NOT NULL,saldo_anterior TEXT NOT NULL,saldo_posterior TEXT NOT NULL);
    INSERT INTO tipo_movimentacao VALUES(1,'ENTRADA',1,'POSITIVO'); INSERT INTO motivo_movimentacao VALUES(1,1,'Saldo inicial',1);");
    return [$pdo,$password,$policy];
}
