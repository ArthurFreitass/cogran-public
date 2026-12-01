<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

final class CargoRepository
{
    public function __construct(private PDO $pdo) {}

    public function all(): array
    {
        $s=$this->pdo->prepare('SELECT id,nome,ativo FROM cargo ORDER BY nome,id');
        $s->execute();return $s->fetchAll();
    }

    public function lockAdministrator(): int
    {
        $s=$this->pdo->prepare("SELECT id FROM cargo WHERE nome=? AND ativo=1 FOR UPDATE");
        $s->execute(['Administrador']);
        $id=$s->fetchColumn();
        if($id===false)throw new \DomainException('Cargo Administrador ativo indisponível.');
        return (int)$id;
    }

    public function active(int $id): ?array
    {
        $s=$this->pdo->prepare('SELECT id,nome,ativo FROM cargo WHERE id=? AND ativo=1 FOR UPDATE');
        $s->execute([$id]);return $s->fetch() ?: null;
    }

    public function permissions(int $id): array
    {
        $s=$this->pdo->prepare('SELECT p.codigo,cp.escopo FROM cargo_permissao cp JOIN permissao p ON p.id=cp.permissao_id WHERE cp.cargo_id=?');
        $s->execute([$id]);$out=[];
        foreach($s as $r)$out[$r['codigo']]=$r['escopo'];
        return $out;
    }
}
