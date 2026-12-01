<?php
declare(strict_types=1);
namespace Cogran\Repositories;

use PDO;

final class AuditoriaRepository
{
    private string $origin;

    public function __construct(private PDO $pdo)
    {
        // Somente o endereço informado pelo servidor; nunca confiar em X-Forwarded-For.
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        $this->origin = PHP_SAPI === 'cli' ? 'CLI'
            : (filter_var($remote, FILTER_VALIDATE_IP) ? $remote : 'WEB');
    }

    public function event(?int $userId, string $action, string $result, string $now, string $entity = 'autenticacao'): void
    {
        // Não persistir login informado, senha, hash, token, cookie ou conteúdo do formulário.
        $this->pdo->prepare('INSERT INTO auditoria (data_hora_utc,usuario_id,acao,entidade,resultado,origem) VALUES (?,?,?,?,?,?)')->execute([$now,$userId,$action,$entity,$result,$this->origin]);
    }

    public function userEdited(int $actorId, int $targetId, array $before, array $after, string $now): void
    {
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_anteriores,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$now,$actorId,'USUARIO_EDITADO','usuario',(string)$targetId,'SUCESSO',json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$this->origin]);
    }

    /** Eventos de domínio M2; recebe somente os campos aprovados pelo Service. */
    public function domainChanged(int $actor,int $id,string $action,string $entity,?array $before,array $after,string $now): void
    {
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_anteriores,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$now,$actor,$action,$entity,(string)$id,'SUCESSO',$before===null?null:json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$this->origin]);
    }

    public function userStateChanged(int $actorId, int $targetId, array $before, array $after, string $now): void
    {
        $action=$after['ativo']===1?'USUARIO_REATIVADO':'USUARIO_DESATIVADO';
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_anteriores,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$now,$actorId,$action,'usuario',(string)$targetId,'SUCESSO',json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$this->origin]);
    }

    public function passwordReset(int $actorId,int $targetId,int $closed,string $now): void
    {
        $state=json_encode(['troca_senha_obrigatoria'=>1,'sessoes_revogadas'=>$closed,'motivo_encerramento'=>'SENHA_ALTERADA'],JSON_THROW_ON_ERROR);
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?)')->execute([$now,$actorId,'SENHA_REDEFINICAO_ADMIN','usuario',(string)$targetId,'SUCESSO',$state,$this->origin]);
    }

    /** Recuperação local sem operador autenticado; não atribuir autoria ao alvo. */
    public function passwordRecovered(int $targetId,int $closed,string $now): void
    {
        $state=json_encode(['troca_senha_obrigatoria'=>1,'sessoes_revogadas'=>$closed,'motivo_encerramento'=>'SENHA_ALTERADA','canal'=>'RECUPERACAO_LOCAL'],JSON_THROW_ON_ERROR);
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?)')->execute([$now,null,'SENHA_RECUPERACAO_CLI','usuario',(string)$targetId,'SUCESSO',$state,'CLI']);
    }

    public function cargoChanged(int $actorId,int $cargoId,string $action,array $before,array $after,string $now): void
    {
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_anteriores,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$now,$actorId,$action,'cargo',(string)$cargoId,'SUCESSO',json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$this->origin]);
    }

    public function userCreated(int $actorId, int $createdId, int $roleId, string $now): void
    {
        // RN045: referência do alvo e estado inicial; não copiar contato ou credenciais.
        $state=json_encode(['cargo_id'=>$roleId,'ativo'=>1,'troca_senha_obrigatoria'=>1],JSON_THROW_ON_ERROR);
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?)')->execute([$now,$actorId,'USUARIO_CRIADO','usuario',(string)$createdId,'SUCESSO',$state,$this->origin]);
    }
}
