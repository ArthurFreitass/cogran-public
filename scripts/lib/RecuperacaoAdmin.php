<?php
declare(strict_types=1);
// Utilitário local excepcional: nenhuma rota HTTP deve importar esta classe.
final class RecuperacaoAdmin
{
    public function __construct(private PDO $pdo, private array $policy) {}

    public function contas(): array
    {
        return $this->pdo->query("SELECT u.id,u.login,c.nome cargo,u.ativo,c.ativo cargo_ativo FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE c.nome='Administrador' ORDER BY u.id")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function selecionar(int $id): array
    {
        foreach ($this->contas() as $row) {
            if ((int)$row['id']===$id && (int)$row['ativo']===1 && (int)$row['cargo_ativo']===1) return $row;
        }
        throw new DomainException('Selecione um Administrador existente com conta e cargo ativos.');
    }

    public function executar(int $id,string $login,string $password,string $confirmation,string $approval): void
    {
        if (PHP_SAPI!=='cli') throw new DomainException('Somente CLI.');
        if ($approval!=='REDEFINIR '.$id || !hash_equals($password,$confirmation)) throw new DomainException('Confirmação divergente ou operação cancelada.');
        if (\Cogran\Services\PoliticaSenha::errors($password,$this->policy)!==[]) throw new DomainException('Senha fora da política vigente.');
        if ($this->pdo->inTransaction()) throw new RuntimeException('Transação externa recusada.');
        $this->pdo->beginTransaction();
        try {
            $role=(new \Cogran\Repositories\CargoRepository($this->pdo))->lockAdministrator();
            $users=new \Cogran\Repositories\UsuarioRepository($this->pdo);
            $row=$users->byId($id);
            if (!$row || (int)$row['cargo_id']!==$role || !(int)$row['ativo'] || !(int)$row['cargo_ativo'] || $row['login']!==$login) throw new DomainException('Conta selecionada indisponível ou alterada.');
            $previous=$users->history($id,$this->policy['historico_senhas']+1);
            $protected=array_slice(array_values(array_unique(array_merge([$row['senha_hash']],$previous))),0,$this->policy['historico_senhas']);
            foreach ($protected as $hash) if (password_verify($password,$hash)) throw new DomainException('Senha reutilizada: escolha outra senha.');
            $hash=password_hash($password,PASSWORD_DEFAULT);
            if (!is_string($hash)) throw new RuntimeException('Hash indisponível.');
            $now=gmdate('Y-m-d H:i:s');
            if (!in_array($row['senha_hash'],$previous,true)) $users->rememberPassword($id,$row['senha_hash'],$now);
            $users->rememberPassword($id,$hash,$now);
            $users->resetPassword($id,$hash);
            $closed=(new \Cogran\Repositories\SessaoRepository($this->pdo))->closeUser($id,$now);
            (new \Cogran\Repositories\AuditoriaRepository($this->pdo))->passwordRecovered($id,$closed,$now);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
