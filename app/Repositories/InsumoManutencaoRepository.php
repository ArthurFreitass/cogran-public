<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

final class InsumoManutencaoRepository
{
    public function __construct(private PDO $pdo) {}
    public function find(int $id): ?array {$s=$this->pdo->prepare('SELECT * FROM insumo WHERE id=? FOR UPDATE');$s->execute([$id]);return $s->fetch()?:null;}
    public function hasMovements(int $id): bool {$s=$this->pdo->prepare('SELECT id FROM movimentacao WHERE insumo_id=? LIMIT 1 FOR UPDATE');$s->execute([$id]);return $s->fetchColumn()!==false;}
    public function pending(int $id): bool {$s=$this->pdo->prepare("SELECT id FROM solicitacao_ajuste WHERE insumo_id=? AND situacao='PENDENTE' LIMIT 1 FOR UPDATE");$s->execute([$id]);return $s->fetchColumn()!==false;}
    public function duplicate(string $code,int $id): bool {$s=$this->pdo->prepare('SELECT id FROM insumo WHERE codigo=? AND id<>?');$s->execute([$code,$id]);return $s->fetchColumn()!==false;}
    public function update(int $id,array $d): void {$this->pdo->prepare('UPDATE insumo SET codigo=?,nome=?,descricao=?,categoria_id=?,unidade_medida_id=? WHERE id=?')->execute([$d['codigo'],$d['nome'],$d['descricao'],$d['categoria_id'],$d['unidade_medida_id'],$id]);}
    public function state(int $id,int $active,?string $reason): void {$this->pdo->prepare('UPDATE insumo SET ativo=?,motivo_desativacao=? WHERE id=?')->execute([$active,$reason,$id]);}
    public function closeVersion(string $table,int $id,string $end): void
    {
        if(!in_array($table,['insumo_custo','insumo_parametro_reposicao'],true))throw new \InvalidArgumentException('Histórico inválido.');
        $this->pdo->prepare('UPDATE '.$table.' SET vigencia_fim=? WHERE id=?')->execute([$end,$id]);
    }
}
