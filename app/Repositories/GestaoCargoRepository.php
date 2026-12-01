<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

final class GestaoCargoRepository
{
    public function __construct(private PDO $pdo) {}

    public function catalog(): array
    {
        return $this->pdo->query('SELECT id,codigo,descricao FROM permissao ORDER BY codigo,id')->fetchAll();
    }

    public function page(string $search, int $page): array
    {
        $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';
        $s=$this->pdo->prepare("SELECT COUNT(*) FROM cargo WHERE nome LIKE ? ESCAPE '!'");
        $s->execute([$like]);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
        $s=$this->pdo->prepare("SELECT c.id,c.nome,c.descricao,c.ativo,
            (SELECT COUNT(*) FROM usuario u WHERE u.cargo_id=c.id) AS usuarios,
            (SELECT COUNT(*) FROM usuario u WHERE u.cargo_id=c.id AND u.ativo=1) AS usuarios_ativos,
            (SELECT COUNT(*) FROM cargo_permissao cp WHERE cp.cargo_id=c.id) AS permissoes
            FROM cargo c WHERE c.nome LIKE ? ESCAPE '!' ORDER BY c.nome,c.id LIMIT ? OFFSET ?");
        $s->bindValue(1,$like);$s->bindValue(2,20,PDO::PARAM_INT);$s->bindValue(3,($page-1)*20,PDO::PARAM_INT);$s->execute();
        return ['items'=>$s->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>$pages,'search'=>$search];
    }

    public function snapshot(int $id): ?array
    {
        $s=$this->pdo->prepare('SELECT id,nome,descricao,ativo FROM cargo WHERE id=? FOR UPDATE');$s->execute([$id]);$row=$s->fetch();
        if(!$row)return null;
        $s=$this->pdo->prepare('SELECT p.codigo,cp.escopo FROM cargo_permissao cp JOIN permissao p ON p.id=cp.permissao_id WHERE cp.cargo_id=? ORDER BY p.codigo FOR UPDATE');$s->execute([$id]);
        $map=[];foreach($s as $r)$map[$r['codigo']]=$r['escopo'];
        $row['permissoes']=$map;return $row;
    }

    public function activeUsersForUpdate(int $id): int
    {
        $s=$this->pdo->prepare('SELECT id FROM usuario WHERE cargo_id=? AND ativo=1 ORDER BY id FOR UPDATE');$s->execute([$id]);return count($s->fetchAll());
    }

    public function nameExists(string $name, int $except=0): bool
    {
        $s=$this->pdo->prepare('SELECT id FROM cargo WHERE nome=? AND id<>?');$s->execute([$name,$except]);return $s->fetchColumn()!==false;
    }

    public function save(?int $id, array $data, array $catalog): int
    {
        if($id===null){$this->pdo->prepare('INSERT INTO cargo(nome,descricao,ativo) VALUES(?,?,?)')->execute([$data['nome'],$data['descricao'],$data['ativo']]);$id=(int)$this->pdo->lastInsertId();}
        else $this->pdo->prepare('UPDATE cargo SET nome=?,descricao=?,ativo=? WHERE id=?')->execute([$data['nome'],$data['descricao'],$data['ativo'],$id]);
        $this->pdo->prepare('DELETE FROM cargo_permissao WHERE cargo_id=?')->execute([$id]);
        $ids=[];foreach($catalog as $permission)$ids[$permission['codigo']]=(int)$permission['id'];
        foreach($data['permissoes'] as $code=>$scope)$this->pdo->prepare('INSERT INTO cargo_permissao(cargo_id,permissao_id,escopo) VALUES(?,?,?)')->execute([$id,$ids[$code],$scope]);
        return $id;
    }
}
