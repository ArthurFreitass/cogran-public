<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

final class CatalogoInsumoRepository
{
    public function __construct(private PDO $pdo,private string $table)
    {
        if(!in_array($table,['categoria','unidade_medida'],true))throw new \InvalidArgumentException('Catálogo inválido.');
    }
    public function find(int $id): ?array
    {
        $s=$this->pdo->prepare('SELECT * FROM '.$this->table.' WHERE id=? FOR UPDATE');$s->execute([$id]);return $s->fetch()?:null;
    }
    public function active(): array
    {
        return $this->pdo->query('SELECT * FROM '.$this->table.' WHERE ativo=1 ORDER BY nome,id')->fetchAll();
    }
    public function page(string $q,int $page): array
    {
        $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$q).'%';
        $where=$this->table==='categoria'?"nome LIKE ? ESCAPE '!'":"(nome LIKE ? ESCAPE '!' OR sigla LIKE ? ESCAPE '!')";
        $args=$this->table==='categoria'?[$like]:[$like,$like];
        $s=$this->pdo->prepare('SELECT COUNT(*) FROM '.$this->table.' WHERE '.$where);$s->execute($args);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
        $s=$this->pdo->prepare('SELECT * FROM '.$this->table.' WHERE '.$where.' ORDER BY nome,id LIMIT 20 OFFSET '.(($page-1)*20));$s->execute($args);
        return ['items'=>$s->fetchAll(),'total'=>$total,'pages'=>$pages,'page'=>$page,'q'=>$q];
    }
    public function duplicate(string $value,int $except=0): bool
    {
        $field=$this->table==='categoria'?'nome':'sigla';
        // Usa a collation efetiva da coluna UNIQUE (utf8mb4_unicode_ci no MariaDB).
        $s=$this->pdo->prepare('SELECT id FROM '.$this->table.' WHERE '.$field.'=? AND id<>?');$s->execute([$value,$except]);return $s->fetchColumn()!==false;
    }
    public function save(?int $id,array $data): int
    {
        $fields=$this->table==='categoria'?['nome','descricao']:['sigla','nome','casas_decimais'];
        $args=array_map(static fn($key)=>$data[$key],$fields);
        if($id===null){$sql='INSERT INTO '.$this->table.' ('.implode(',',$fields).',ativo) VALUES ('.implode(',',array_fill(0,count($fields),'?')).',1)';}
        else{$sql='UPDATE '.$this->table.' SET '.implode(',',array_map(static fn($key)=>$key.'=?',$fields)).' WHERE id=?';$args[]=$id;}
        $this->pdo->prepare($sql)->execute($args);return $id??(int)$this->pdo->lastInsertId();
    }
    public function hasItems(int $id,bool $activeOnly=false): bool
    {
        $field=$this->table==='categoria'?'categoria_id':'unidade_medida_id';
        $s=$this->pdo->prepare('SELECT id FROM insumo WHERE '.$field.'=?'.($activeOnly?' AND ativo=1':'').' ORDER BY id FOR UPDATE');$s->execute([$id]);return $s->fetchColumn()!==false;
    }
    public function hasMovements(int $id): bool
    {
        $s=$this->pdo->prepare('SELECT m.id FROM movimentacao m JOIN insumo i ON i.id=m.insumo_id WHERE i.unidade_medida_id=? LIMIT 1 FOR UPDATE');$s->execute([$id]);return $s->fetchColumn()!==false;
    }
    public function deactivate(int $id): void
    {
        $this->pdo->prepare('UPDATE categoria SET ativo=0 WHERE id=?')->execute([$id]);
    }
}
