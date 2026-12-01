<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m3_integrado.php';
/** Aproximação SQLite em memória. Locks e DDL nativos são testados separadamente. */
function memoriaM4(): array
{
    [$p,$password,$policy]=memoriaM3Integrado();
    $p->exec("DROP TABLE solicitacao_ajuste;
        INSERT INTO permissao VALUES(30,'realizar_inventario'),(31,'encerrar_inventario'),(32,'consultar_divergencias'),(33,'solicitar_ajuste'),(34,'aprovar_ajuste'),(35,'registrar_producao');
        INSERT INTO cargo_permissao VALUES(1,30,NULL),(1,31,NULL),(1,32,NULL),(1,33,NULL),(1,34,NULL);
        INSERT INTO cargo VALUES(4,'Gestor fictício',1),(5,'Operador fictício',1),(6,'Supervisor fictício',1),(7,'Auditor fictício',1);
        INSERT INTO cargo_permissao VALUES(4,30,NULL),(4,31,NULL),(4,32,NULL),(4,33,NULL),(4,34,NULL),(5,30,NULL),(5,32,NULL),(5,33,NULL),(6,32,'CONSUMO'),(6,35,NULL),(7,32,NULL);
        CREATE TABLE inventario(id INTEGER PRIMARY KEY AUTOINCREMENT,tipo TEXT,situacao TEXT,escopo_tipo TEXT,categoria_id INTEGER REFERENCES categoria(id),data_hora_corte TEXT,motivo TEXT,criado_por_id INTEGER REFERENCES usuario(id),criado_em TEXT,concluido_por_id INTEGER REFERENCES usuario(id),concluido_em TEXT,chave_abertura TEXT UNIQUE,assinatura_abertura TEXT,politica_snapshot TEXT);
        CREATE TABLE inventario_responsavel(inventario_id INTEGER REFERENCES inventario(id),usuario_id INTEGER REFERENCES usuario(id),PRIMARY KEY(inventario_id,usuario_id));
        CREATE TABLE inventario_item(id INTEGER PRIMARY KEY AUTOINCREMENT,inventario_id INTEGER REFERENCES inventario(id),insumo_id INTEGER REFERENCES insumo(id),saldo_virtual_corte TEXT,codigo_corte TEXT,nome_corte TEXT,categoria_id_corte INTEGER,categoria_nome_corte TEXT,unidade_sigla_corte TEXT,casas_decimais_corte INTEGER,custo_unitario_corte TEXT,custo_id_corte INTEGER,movimento_corte_id INTEGER,UNIQUE(inventario_id,insumo_id));
        CREATE TABLE contagem_fisica(id INTEGER PRIMARY KEY AUTOINCREMENT,inventario_item_id INTEGER REFERENCES inventario_item(id),versao INTEGER CHECK(versao BETWEEN 1 AND 65535),quantidade TEXT CHECK(CAST(quantidade AS NUMERIC)>=0),observacao TEXT,contador_id INTEGER REFERENCES usuario(id),data_hora_contagem TEXT,importacao_id INTEGER,UNIQUE(inventario_item_id,versao));
        CREATE TABLE causa_divergencia(id INTEGER PRIMARY KEY,nome TEXT,ativo INTEGER);
        INSERT INTO causa_divergencia VALUES(1,'Causa fictícia de teste',1),(2,'Causa fictícia inativa',0);
        CREATE TABLE divergencia(id INTEGER PRIMARY KEY AUTOINCREMENT,inventario_item_id INTEGER REFERENCES inventario_item(id) UNIQUE,classificacao_tolerancia TEXT,situacao_tratamento TEXT,diferenca_quantidade TEXT,percentual_divergencia TEXT,valor_divergencia TEXT,causa_divergencia_id INTEGER REFERENCES causa_divergencia(id),classificado_por_id INTEGER REFERENCES usuario(id),classificado_em TEXT,contagem_referencia_id INTEGER REFERENCES contagem_fisica(id),percentual_aproximado INTEGER DEFAULT 0,valor_aproximado INTEGER DEFAULT 0);
        CREATE TABLE solicitacao_ajuste(id INTEGER PRIMARY KEY AUTOINCREMENT,divergencia_id INTEGER REFERENCES divergencia(id),insumo_id INTEGER REFERENCES insumo(id),quantidade_sugerida TEXT,quantidade_solicitada TEXT CHECK(CAST(quantidade_solicitada AS NUMERIC)<>0),motivo TEXT,causa_divergencia_id INTEGER REFERENCES causa_divergencia(id),situacao TEXT,solicitante_id INTEGER REFERENCES usuario(id),data_hora_solicitacao TEXT,aprovador_id INTEGER REFERENCES usuario(id),data_hora_decisao TEXT,quantidade_aprovada TEXT,motivo_decisao TEXT,chave_solicitacao TEXT UNIQUE,assinatura_solicitacao TEXT,justificativa_quantidade TEXT,codigo_insumo_solicitado TEXT,nome_insumo_solicitado TEXT,unidade_sigla_solicitada TEXT,casas_decimais_solicitadas INTEGER,divergencia_pendente_id INTEGER GENERATED ALWAYS AS(CASE WHEN situacao='PENDENTE' THEN divergencia_id ELSE NULL END) STORED UNIQUE,CHECK(aprovador_id IS NULL OR aprovador_id<>solicitante_id));
        CREATE UNIQUE INDEX m4_movimento_ajuste ON movimentacao(solicitacao_ajuste_id);");
    foreach([4,5,6,7] as $role)$p->prepare("INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?, ?,1,0,'2026-01-01')")->execute(['Pessoa fictícia '.$role,'pessoa-fixture-'.$role,password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),$role]);
    // ID de usuário é obtido pelo cargo, nunca presumido nos testes.
    foreach(['inventario_item','contagem_fisica','inventario_responsavel'] as $table){foreach(['UPDATE','DELETE'] as $op)$p->exec('CREATE TRIGGER m4_'.strtolower($op).'_'.$table.' BEFORE '.$op.' ON '.$table." BEGIN SELECT RAISE(ABORT,'Histórico M4 imutável'); END;");}
    $p->exec("CREATE TRIGGER m4_contagem_insert BEFORE INSERT ON contagem_fisica WHEN (SELECT v.situacao FROM inventario v JOIN inventario_item i ON i.inventario_id=v.id WHERE i.id=NEW.inventario_item_id) NOT IN('ABERTO','EM_CONTAGEM') BEGIN SELECT RAISE(ABORT,'Inventário fechado'); END;");
    return [$p,$password,$policy];
}
function m4User(PDO $p,int $role): int {return (int)$p->query('SELECT id FROM usuario WHERE cargo_id='.$role.' ORDER BY id LIMIT 1')->fetchColumn();}
function m4OpenInput($s,int $actor,string $key,array $change=[]): array
{
    $f=$s->newForm($actor,$key);return array_replace(['_versao'=>$f['version'],'_operacao'=>$f['operation'],'tipo'=>'QUINZENAL','escopo_tipo'=>'LISTA','categoria_id'=>'','insumos'=>['1'],'responsaveis'=>[(string)$actor],'motivo'=>'','confirmar'=>'1'],$change);
}
