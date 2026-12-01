<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

/** Persistência mínima da entrada de cadastro; não oferece operações gerais M3. */
final class EntradaInicialRepository
{
    public function __construct(private PDO $pdo) {}
    public function lockNewItem(int $id): bool
    {
        $s=$this->pdo->prepare('SELECT id FROM insumo WHERE id=? FOR UPDATE');$s->execute([$id]);if($s->fetchColumn()===false)throw new \OutOfBoundsException('Insumo não encontrado.');
        $s=$this->pdo->prepare('SELECT id FROM movimentacao WHERE insumo_id=? LIMIT 1 FOR UPDATE');$s->execute([$id]);return $s->fetchColumn()===false;
    }
    public function type(): ?int
    {
        $s=$this->pdo->prepare("SELECT id FROM tipo_movimentacao WHERE codigo='ENTRADA' AND ativo=1 AND efeito_saldo='POSITIVO' FOR UPDATE");$s->execute();$id=$s->fetchColumn();return $id===false?null:(int)$id;
    }
    public function reasons(int $type): array
    {
        $s=$this->pdo->prepare("SELECT id FROM motivo_movimentacao WHERE tipo_movimentacao_id=? AND nome='Saldo inicial' AND ativo=1 ORDER BY id FOR UPDATE");$s->execute([$type]);return $s->fetchAll(PDO::FETCH_COLUMN);
    }
    public function insert(int $id,int $actor,int $type,int $reason,string $quantity,string $cost,string $now): int
    {
        $this->pdo->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,motivo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,justificativa,custo_unitario,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior) VALUES(?,?,?,?,1,?,?,?,?,?,'MANUAL',0,'CONFIRMADA',?,?)")->execute([$id,$type,$reason,$quantity,$now,$now,$actor,'Saldo inicial do cadastro RF008',$cost,'0.0000',$quantity]);return (int)$this->pdo->lastInsertId();
    }
}
