<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

final class AjusteRepository
{
    private InventarioRepository $sql;
    public function __construct(private PDO $pdo) {$this->sql=new InventarioRepository($pdo);}
    private function columns(): string {return 's.id,s.divergencia_id,s.insumo_id,s.quantidade_sugerida,s.quantidade_solicitada,s.motivo,s.causa_divergencia_id,s.situacao,s.solicitante_id,s.data_hora_solicitacao,s.aprovador_id,s.data_hora_decisao,s.quantidade_aprovada,s.motivo_decisao,s.justificativa_quantidade,s.codigo_insumo_solicitado,s.nome_insumo_solicitado,s.unidade_sigla_solicitada,s.casas_decimais_solicitadas';}
    public function byId(int $id,bool $lock=false): array
    {
        $r=$this->sql->rows('SELECT '.$this->columns().' FROM solicitacao_ajuste s WHERE s.id=?'.($lock?' FOR UPDATE':''),[$id]);if(!$r)throw new \OutOfBoundsException('Solicitação não encontrada.');return $r[0];
    }
    public function opening(string $key): ?array {return $this->sql->rows('SELECT id,assinatura_solicitacao FROM solicitacao_ajuste WHERE chave_solicitacao=? FOR UPDATE',[$key])[0]??null;}
    public function pending(int $divergence): bool {return (bool)$this->sql->rows("SELECT id FROM solicitacao_ajuste WHERE divergencia_id=? AND situacao='PENDENTE' FOR UPDATE",[$divergence]);}
    public function create(array $d): int {$this->sql->execute('INSERT INTO solicitacao_ajuste('.implode(',',array_keys($d)).') VALUES('.implode(',',array_fill(0,count($d),'?')).')',array_values($d));return (int)$this->pdo->lastInsertId();}
    public function decide(int $id,string $decision,int $actor,string $now,?string $quantity,string $reason): void {$this->sql->execute('UPDATE solicitacao_ajuste SET situacao=?,aprovador_id=?,data_hora_decisao=?,quantidade_aprovada=?,motivo_decisao=? WHERE id=?',[$decision,$actor,$now,$quantity,$reason===''?null:$reason,$id]);}
    public function forDivergence(int $id): array {return $this->sql->rows('SELECT '.$this->columns().',m.id movimentacao_id FROM solicitacao_ajuste s LEFT JOIN movimentacao m ON m.solicitacao_ajuste_id=s.id WHERE s.divergencia_id=? ORDER BY s.id',[$id]);}
    public function forInventory(int $id): array {return $this->sql->rows('SELECT '.$this->columns().',m.id movimentacao_id FROM solicitacao_ajuste s JOIN divergencia d ON d.id=s.divergencia_id JOIN inventario_item it ON it.id=d.inventario_item_id LEFT JOIN movimentacao m ON m.solicitacao_ajuste_id=s.id WHERE it.inventario_id=? ORDER BY s.id',[$id]);}
    public function movement(int $id): ?int {$r=$this->sql->rows('SELECT id FROM movimentacao WHERE solicitacao_ajuste_id=?',[$id]);return $r?(int)$r[0]['id']:null;}
    public function search(?int $actor,?string $state,int $page): array
    {
        $w=[];$a=[];if($actor!==null){$w[]='s.solicitante_id=?';$a[]=$actor;}if($state!==null){$w[]='s.situacao=?';$a[]=$state;}$where=$w?' WHERE '.implode(' AND ',$w):'';
        $total=(int)$this->sql->rows('SELECT COUNT(*) n FROM solicitacao_ajuste s'.$where,$a)[0]['n'];$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);$rows=$this->sql->rows('SELECT '.$this->columns().' FROM solicitacao_ajuste s'.$where.' ORDER BY s.id DESC LIMIT 20 OFFSET '.(($page-1)*20),$a);return compact('rows','total','page','pages');
    }
    public function adjustmentType(): int
    {
        $r=$this->sql->rows("SELECT id FROM tipo_movimentacao WHERE codigo='AJUSTE' AND ativo=1 AND efeito_saldo='VARIAVEL' FOR UPDATE");if(!$r)throw new \InvalidArgumentException('Catálogo AJUSTE indisponível.');return (int)$r[0]['id'];
    }
    public function productionRequest(int $id,bool $lock=false): array
    {
        $r=$this->sql->rows('SELECT id,situacao,insumo_id,codigo_insumo_solicitado,nome_insumo_solicitado,solicitante_id,data_hora_solicitacao FROM solicitacao_ajuste WHERE id=?'.($lock?' FOR UPDATE':''),[$id]);if(!$r)throw new \OutOfBoundsException('Solicitação não encontrada.');return $r[0];
    }
    public function productionSearch(?string $state,int $page): array
    {
        $where=$state===null?'':' WHERE situacao=?';$args=$state===null?[]:[$state];$total=(int)$this->sql->rows('SELECT COUNT(*) n FROM solicitacao_ajuste'.$where,$args)[0]['n'];$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
        $rows=$this->sql->rows('SELECT id,situacao,codigo_insumo_solicitado,nome_insumo_solicitado,solicitante_id,data_hora_solicitacao FROM solicitacao_ajuste'.$where.' ORDER BY id DESC LIMIT 20 OFFSET '.(($page-1)*20),$args);return compact('rows','total','page','pages');
    }
}
