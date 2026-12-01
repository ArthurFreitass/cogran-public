<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

class UsuarioRepository
{
    public function __construct(private PDO $pdo) {}

    public function byLogin(string $login): ?array
    {
        $stmt = $this->pdo->prepare('SELECT u.*, c.nome AS cargo_nome, c.ativo AS cargo_ativo FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.login=? FOR UPDATE');
        $stmt->execute([$login]);
        return $stmt->fetch() ?: null;
    }

    public function byId(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT u.*, c.nome AS cargo_nome, c.ativo AS cargo_ativo FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.id=? FOR UPDATE');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function attempts(int $id, int $attempts, ?string $until): void
    {
        $this->pdo->prepare('UPDATE usuario SET tentativas_falhas=?, bloqueado_ate=? WHERE id=?')->execute([$attempts, $until, $id]);
    }

    public function password(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE usuario SET senha_hash=?, troca_senha_obrigatoria=0, tentativas_falhas=0, bloqueado_ate=NULL WHERE id=?')->execute([$hash, $id]);
    }

    public function rememberPassword(int $id, string $hash, string $now): void
    {
        $this->pdo->prepare('INSERT INTO senha_historico (usuario_id,senha_hash,criado_em) VALUES (?,?,?)')->execute([$id, $hash, $now]);
    }

    public function resetPassword(int $id, string $hash): void
    {
        // Preserva situação, cargo, motivo e bloqueios existentes (D21 não redefine desbloqueio).
        $s=$this->pdo->prepare('UPDATE usuario SET senha_hash=?,troca_senha_obrigatoria=1 WHERE id=?');
        $s->execute([$hash,$id]);
        if($s->rowCount()!==1)throw new \RuntimeException('Não foi possível atualizar a credencial.');
    }

    public function history(int $id, int $limit): array
    {
        if($limit<1)return [];
        $stmt = $this->pdo->prepare('SELECT senha_hash FROM senha_historico WHERE usuario_id=? ORDER BY criado_em DESC,id DESC');
        $stmt->bindValue(1, $id, PDO::PARAM_INT);
        $stmt->execute();
        // Deduplicar antes de limitar e com comparação binária PHP, não collation CI.
        $history=[];
        while(($hash=$stmt->fetchColumn())!==false){
            if(!in_array($hash,$history,true))$history[]=$hash;
            if(count($history)>=$limit)break;
        }
        $stmt->closeCursor();return $history;
    }

    /** RF003: seleção explícita; nunca retorna credenciais na listagem. */
    public function page(array $filters, int $page, int $size = 20): array
    {
        $where=[];$args=[];
        if($filters['q']!=='') {
            $where[]="(u.nome LIKE ? ESCAPE '!' OR u.login LIKE ? ESCAPE '!')";
            $like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$filters['q']).'%';
            $args[]=$like;$args[]=$like;
        }
        if($filters['cargo_id']!==null){$where[]='u.cargo_id=?';$args[]=$filters['cargo_id'];}
        if($filters['ativo']!==''){$where[]='u.ativo=?';$args[]=(int)$filters['ativo'];}
        $clause=$where?' WHERE '.implode(' AND ',$where):'';
        $s=$this->pdo->prepare('SELECT COUNT(*) FROM usuario u'.$clause);$s->execute($args);$total=(int)$s->fetchColumn();
        $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);
        $s=$this->pdo->prepare('SELECT u.id,u.nome,u.login,u.cargo_id,u.ativo,u.troca_senha_obrigatoria,c.nome AS cargo_nome,c.ativo AS cargo_ativo FROM usuario u JOIN cargo c ON c.id=u.cargo_id'.$clause.' ORDER BY u.nome,u.id LIMIT ? OFFSET ?');
        foreach($args as $i=>$arg)$s->bindValue($i+1,$arg,is_int($arg)?PDO::PARAM_INT:PDO::PARAM_STR);
        $s->bindValue(count($args)+1,$size,PDO::PARAM_INT);$s->bindValue(count($args)+2,($page-1)*$size,PDO::PARAM_INT);$s->execute();
        return ['items'=>$s->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>$pages];
    }

    public function loginExists(string $login): bool
    {
        $s=$this->pdo->prepare('SELECT id FROM usuario WHERE login=?');$s->execute([$login]);return $s->fetchColumn()!==false;
    }

    public function editable(int $id): ?array
    {
        $s=$this->pdo->prepare('SELECT u.id,u.nome,u.login,u.email,u.matricula,u.cargo_id,u.ativo,c.nome AS cargo_nome FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.id=? FOR UPDATE');
        $s->execute([$id]);return $s->fetch()?:null;
    }

    public function stateDetails(int $id): ?array
    {
        $s=$this->pdo->prepare('SELECT u.id,u.nome,u.cargo_id,u.ativo,u.motivo_desativacao,c.nome AS cargo_nome FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.id=? FOR UPDATE');
        $s->execute([$id]);return $s->fetch()?:null;
    }

    public function pendingAdjustments(int $id): int
    {
        $s=$this->pdo->prepare("SELECT COUNT(*) FROM solicitacao_ajuste WHERE solicitante_id=? AND situacao='PENDENTE'");
        $s->execute([$id]);return (int)$s->fetchColumn();
    }

    public function changeState(int $id, int $active, ?string $reason): void
    {
        $this->pdo->prepare('UPDATE usuario SET ativo=?,motivo_desativacao=? WHERE id=?')->execute([$active,$reason,$id]);
    }

    /** Somente apresentação; decisões de escrita usam administratorCount sob lock. */
    public function activeAdministratorCountForDisplay(): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.ativo=1 AND c.ativo=1 AND c.nome='Administrador'")->fetchColumn();
    }

    public function administratorCount(int $role): int
    {
        $s=$this->pdo->prepare('SELECT id FROM usuario WHERE cargo_id=? AND ativo=1 ORDER BY id FOR UPDATE');
        $s->execute([$role]);return count($s->fetchAll());
    }

    /** RF004 A2/RN046: todos os vínculos FK reais, não só movimentações. */
    public function linked(int $id): bool
    {
        $refs=[];
        if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
            foreach($this->pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN) as $table){
                if(!preg_match('/\A[a-z_][a-z0-9_]*\z/',$table))continue;
                foreach($this->pdo->query('PRAGMA foreign_key_list('.$table.')')->fetchAll() as $fk)if($fk['table']==='usuario')$refs[]=[$table,$fk['from']];
            }
        } else {
            $s=$this->pdo->prepare("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='usuario'");$s->execute();
            foreach($s as $r)$refs[]=[$r['TABLE_NAME'],$r['COLUMN_NAME']];
        }
        foreach($refs as [$table,$column]){
            if(!preg_match('/\A[a-z_][a-z0-9_]*\z/',$table)||!preg_match('/\A[a-z_][a-z0-9_]*\z/',$column))throw new \RuntimeException('Referência de dados inválida.');
            $s=$this->pdo->prepare('SELECT 1 FROM '.$table.' WHERE '.$column.'=? LIMIT 1');$s->execute([$id]);if($s->fetchColumn()!==false)return true;
        }
        $s=$this->pdo->prepare("SELECT 1 FROM auditoria WHERE entidade='usuario' AND entidade_id=? LIMIT 1");$s->execute([(string)$id]);return $s->fetchColumn()!==false;
    }

    public function updateAdministrative(int $id, array $data): void
    {
        $s=$this->pdo->prepare('UPDATE usuario SET nome=?,login=?,email=?,matricula=?,cargo_id=? WHERE id=?');
        $s->execute([$data['nome'],$data['login'],$data['email']!==''?$data['email']:null,$data['matricula']!==''?$data['matricula']:null,$data['cargo_id'],$id]);
    }

    public function create(array $data, string $hash, string $now): int
    {
        $s=$this->pdo->prepare('INSERT INTO usuario(nome,login,email,matricula,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,tentativas_falhas,criado_em) VALUES(?,?,?,?,?,?,1,1,0,?)');
        $s->execute([$data['nome'],$data['login'],$data['email']!==''?$data['email']:null,$data['matricula']!==''?$data['matricula']:null,$hash,$data['cargo_id'],$now]);
        return (int)$this->pdo->lastInsertId();
    }
}
