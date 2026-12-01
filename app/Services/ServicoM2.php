<?php
declare(strict_types=1);
namespace Cogran\Services;

use Cogran\Repositories\{UsuarioRepository,CargoRepository,CargoPermissaoRepository,AuditoriaRepository};
use PDO;
use Throwable;
use DomainException;

abstract class ServicoM2
{
    protected AuditoriaRepository $audit;
    public function __construct(protected PDO $pdo,protected array $policy)
    {
        $this->audit=new AuditoriaRepository($pdo);
    }

    protected function atomic(int $actor,string $permission,callable $operation,?string $scope=null): array
    {
        $joined=LoteImportacao::id($this->pdo)!==null;
        if(!$joined)$this->pdo->beginTransaction();
        try{
            // Mesmo lock administrativo do M1; serializa cadastros/seleções M2.
            (new CargoRepository($this->pdo))->lockAdministrator();
            $user=(new UsuarioRepository($this->pdo))->byId($actor);
            $permissions=(new CargoPermissaoRepository($this->pdo))->forUser($actor);
            if(!$user||!$user['ativo']||!$user['cargo_ativo']||$user['troca_senha_obrigatoria']
                ||($user['bloqueado_ate']!==null&&strtotime($user['bloqueado_ate'].' UTC')>time())
                ||!AutorizacaoService::allows($permissions,$permission,$scope))throw new DomainException('Acesso negado.');
            $out=$operation($permissions);if(!$joined)$this->pdo->commit();return $out;
        }catch(Throwable $e){
            if(!$joined&&$this->pdo->inTransaction())$this->pdo->rollBack();
            if(!$joined&&$e instanceof DomainException)(new AutenticacaoService($this->pdo,$this->policy))->denied($actor,$permission);
            if($e instanceof \PDOException){
                $driver=(int)($e->errorInfo[1]??0);
                if($driver===1062||($e->getCode()==='23000'&&$driver===19))throw new ConflitoEdicaoException('O identificador já existe ou houve conflito de cadastro. Reabra o formulário.');
            }
            throw $e;
        }
    }

    protected function version(int $actor,string $key,array $state): string
    {
        if($key==='')throw new \RuntimeException('Sessão de cadastro indisponível.');
        return hash_hmac('sha256',json_encode([$actor,$state],JSON_THROW_ON_ERROR),$key);
    }

    protected function checkVersion(int $actor,string $key,array $state,array $input): void
    {
        if(!is_string($input['_versao']??null)||!hash_equals($this->version($actor,$key,$state),$input['_versao']))throw new ConflitoEdicaoException('Os dados mudaram ou o formulário expirou. Reabra com os dados atuais.');
    }
}
