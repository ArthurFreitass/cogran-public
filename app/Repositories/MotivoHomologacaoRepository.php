<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

/** Persistência dos dois cadastros provisórios autorizados RF017/RF018. */
final class MotivoHomologacaoRepository
{
    public function __construct(private PDO $pdo) {}
    public function tipo(bool $lock,string $codigo='SAIDA'): ?array
    {
        if(!in_array($codigo,['SAIDA','PERDA'],true)) throw new \DomainException('Tipo de homologação não autorizado.');
        $s=$this->pdo->prepare('SELECT id,codigo,ativo,efeito_saldo FROM tipo_movimentacao WHERE codigo=?'.($lock?' FOR UPDATE':''));
        $s->execute([$codigo]); return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public function motivos(int $tipo,bool $lock): array
    {
        $s=$this->pdo->prepare('SELECT id,nome,ativo,tipo_movimentacao_id FROM motivo_movimentacao WHERE tipo_movimentacao_id=? ORDER BY id'.($lock?' FOR UPDATE':''));
        $s->execute([$tipo]); return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function inserir(int $tipo,string $nome): int
    {
        $this->pdo->prepare('INSERT INTO motivo_movimentacao(tipo_movimentacao_id,nome,ativo) VALUES(?,?,1)')->execute([$tipo,$nome]);
        return (int)$this->pdo->lastInsertId();
    }
    public function auditar(int $id,int $tipo,string $nome,string $rf='RF017'): void
    {
        if(!in_array($rf,['RF017','RF018'],true)) throw new \DomainException('Cadastro não autorizado.');
        $state=json_encode(['nome'=>$nome,'tipo_movimentacao_id'=>$tipo,'tipo'=>$rf==='RF017'?'SAIDA':'PERDA','ativo'=>1,'ambiente'=>'B','provisorio_homologacao'=>true,'finalidade'=>'Homologação '.$rf.'; não é motivo operacional oficial'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $this->pdo->prepare('INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_posteriores,origem) VALUES(?,?,?,?,?,?,?,?)')->execute([gmdate('Y-m-d H:i:s'),null,$rf==='RF017'?'MOTIVO_HOMOLOGACAO_CADASTRADO':'CAUSA_HOMOLOGACAO_CADASTRADA','motivo_movimentacao',(string)$id,'SUCESSO',$state,'CLI']);
    }
}
