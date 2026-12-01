<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

final class SessaoRepository
{
    public function __construct(private PDO $pdo) {}

    public function snapshotReady(): bool
    {
        $sql=$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?"SELECT COUNT(*) FROM pragma_table_info('sessao') WHERE name='inatividade_segundos_inicio'":"SELECT COUNT(*) FROM information_schema.COLUMNS c WHERE c.TABLE_SCHEMA=DATABASE() AND c.TABLE_NAME='sessao' AND c.COLUMN_NAME='inatividade_segundos_inicio' AND c.COLUMN_TYPE LIKE 'int%unsigned' AND c.IS_NULLABLE='YES' AND EXISTS(SELECT 1 FROM information_schema.TABLE_CONSTRAINTS t WHERE t.CONSTRAINT_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME AND t.CONSTRAINT_NAME='ck_m9_sessao_inatividade_inicio' AND t.CONSTRAINT_TYPE='CHECK')";return (int)$this->pdo->query($sql)->fetchColumn()===1;
    }
    public function create(int $userId, string $hash, string $now, string $expires,?int $idle=null): void
    {
        if($this->snapshotReady()){
            if($idle===null||$idle<60||$idle>43200)throw new \RuntimeException('Prazo de sessão incompatível com a fotografia de segurança.');
            $this->pdo->prepare('INSERT INTO sessao (token_hash,usuario_id,iniciada_em,ultima_atividade_em,expira_em,inatividade_segundos_inicio) VALUES (?,?,?,?,?,?)')->execute([$hash,$userId,$now,$now,$expires,$idle]);return;
        }
        $this->pdo->prepare('INSERT INTO sessao (token_hash,usuario_id,iniciada_em,ultima_atividade_em,expira_em) VALUES (?,?,?,?,?)')->execute([$hash,$userId,$now,$now,$expires]);
    }

    public function find(string $hash, bool $lock = true): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sessao WHERE token_hash=?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$hash]);
        return $stmt->fetch() ?: null;
    }

    public function touch(int $id, string $now, string $expires): void
    {
        $this->pdo->prepare('UPDATE sessao SET ultima_atividade_em=?, expira_em=? WHERE id=? AND encerrada_em IS NULL')->execute([$now,$expires,$id]);
    }

    public function close(int $id, string $now, string $reason): void
    {
        $this->pdo->prepare('UPDATE sessao SET encerrada_em=?, motivo_encerramento=? WHERE id=? AND encerrada_em IS NULL')->execute([$now,$reason,$id]);
    }

    public function closeForDeactivation(int $id, string $now): void
    {
        $this->pdo->prepare("UPDATE sessao SET encerrada_em=?, motivo_encerramento='CONTA_DESATIVADA' WHERE usuario_id=? AND encerrada_em IS NULL")->execute([$now,$id]);
    }

    public function closeUser(int $id, string $now): int
    {
        $s=$this->pdo->prepare("UPDATE sessao SET encerrada_em=?, motivo_encerramento='SENHA_ALTERADA' WHERE usuario_id=? AND encerrada_em IS NULL");
        $s->execute([$now,$id]);return $s->rowCount();
    }
}
