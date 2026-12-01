<?php
declare(strict_types=1);
require_once __DIR__.'/memoria_m5.php';
function memoriaM6(): array
{
    [$p,$password,$policy]=memoriaM5();
    $p->exec("CREATE TABLE importacao(id INTEGER PRIMARY KEY AUTOINCREMENT,tipo TEXT,formato TEXT,nome_arquivo TEXT,hash_arquivo TEXT,versao_modelo TEXT,modo TEXT,situacao TEXT,total_lidas INTEGER,total_aceitas INTEGER,total_rejeitadas INTEGER,justificativa_reimportacao TEXT,usuario_id INTEGER REFERENCES usuario(id),data_hora TEXT,chave_operacao TEXT UNIQUE,CHECK(total_lidas=total_aceitas+total_rejeitadas));
        CREATE TABLE importacao_erro(id INTEGER PRIMARY KEY AUTOINCREMENT,importacao_id INTEGER REFERENCES importacao(id),numero_linha INTEGER,coluna TEXT,motivo TEXT,severidade TEXT);
        INSERT INTO permissao VALUES(60,'importar_arquivos'),(61,'exportar_dados');
        INSERT INTO cargo_permissao VALUES(1,60,NULL),(1,61,NULL),(4,60,NULL),(4,61,NULL),(7,61,NULL),(6,61,'CONSUMO');
        INSERT INTO cargo_permissao SELECT 7,id,NULL FROM permissao WHERE codigo='consultar_insumos';
        UPDATE cargo_permissao SET escopo=NULL WHERE cargo_id=7 AND permissao_id IN(SELECT id FROM permissao WHERE codigo='consultar_trilha_auditoria');");
    return [$p,$password,$policy];
}
