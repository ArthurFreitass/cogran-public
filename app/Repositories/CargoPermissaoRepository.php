<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

final class CargoPermissaoRepository
{
    public function __construct(private PDO $pdo) {}

    public function forUser(int $id): array
    {
        $stmt=$this->pdo->prepare('SELECT p.codigo,cp.escopo FROM usuario u JOIN cargo c ON c.id=u.cargo_id JOIN cargo_permissao cp ON cp.cargo_id=c.id JOIN permissao p ON p.id=cp.permissao_id WHERE u.id=? AND u.ativo=1 AND c.ativo=1');
        $stmt->execute([$id]);
        $permissions=[];
        foreach ($stmt as $row) {
            $permissions[$row['codigo']]=$row['escopo'];
        }
        return $permissions;
    }
}
