<?php
declare(strict_types=1);
// Exclusivo dos testes: nunca carrega a configuração/conexão MariaDB.
require_once dirname(__DIR__, 2) . '/app/Core/Autoload.php';

class MemoriaM1PDO extends PDO
{
    public bool $falharConexao = false;
    public ?string $falharSql = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->falharSql !== null && strpos($query, $this->falharSql) !== false) {
            throw new PDOException('Falha simulada, sem detalhes privados.');
        }
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }

    public function beginTransaction(): bool
    {
        if ($this->falharConexao) throw new PDOException('Comunicação simulada indisponível.');
        return parent::beginTransaction();
    }
}

function memoriaM1(?MemoriaM1PDO $pdo = null): array
{
    $pdo = $pdo ?? new MemoriaM1PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA foreign_keys=ON;
    CREATE TABLE cargo(id INTEGER PRIMARY KEY,nome TEXT UNIQUE,ativo INTEGER);
    CREATE TABLE usuario(id INTEGER PRIMARY KEY AUTOINCREMENT,nome TEXT,login TEXT UNIQUE COLLATE NOCASE,email TEXT,matricula TEXT,senha_hash TEXT,cargo_id INTEGER REFERENCES cargo(id),ativo INTEGER,troca_senha_obrigatoria INTEGER,tentativas_falhas INTEGER DEFAULT 0,bloqueado_ate TEXT,criado_em TEXT);
    CREATE TABLE permissao(id INTEGER PRIMARY KEY,codigo TEXT UNIQUE);
    CREATE TABLE cargo_permissao(cargo_id INTEGER REFERENCES cargo(id),permissao_id INTEGER REFERENCES permissao(id),escopo TEXT,PRIMARY KEY(cargo_id,permissao_id));
    CREATE TABLE sessao(id INTEGER PRIMARY KEY,token_hash TEXT UNIQUE,usuario_id INTEGER REFERENCES usuario(id),iniciada_em TEXT,ultima_atividade_em TEXT,expira_em TEXT,encerrada_em TEXT,motivo_encerramento TEXT);
    CREATE TABLE senha_historico(id INTEGER PRIMARY KEY,usuario_id INTEGER REFERENCES usuario(id),senha_hash TEXT,criado_em TEXT);
    CREATE TABLE auditoria(id INTEGER PRIMARY KEY,data_hora_utc TEXT,usuario_id INTEGER REFERENCES usuario(id),acao TEXT,entidade TEXT,entidade_id TEXT,resultado TEXT,valores_anteriores TEXT,valores_posteriores TEXT,origem TEXT);
    INSERT INTO cargo VALUES(1,\'Administrador\',1),(2,\'Consulta ficticia\',1),(3,\'Inativo ficticio\',0);
    INSERT INTO permissao VALUES(1,\'visualizar_dashboard\'),(2,\'gerenciar_usuarios\'),(3,\'gerenciar_cargos_permissoes\');
    INSERT INTO cargo_permissao VALUES(1,1,NULL),(1,2,NULL),(1,3,NULL),(2,1,\'REDUZIDO\');');
    $pdo->exec('ALTER TABLE usuario ADD COLUMN motivo_desativacao TEXT;
        CREATE TABLE solicitacao_ajuste(id INTEGER PRIMARY KEY,solicitante_id INTEGER REFERENCES usuario(id),situacao TEXT);');
    $password = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,1,1,0,?)')->execute(['Pessoa ficticia','admin-fixture',password_hash($password,PASSWORD_DEFAULT),'2033-05-18 03:33:20']);
    return [$pdo, $password, require dirname(__DIR__, 2) . '/config/auth.php'];
}
