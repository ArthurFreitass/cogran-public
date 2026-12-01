<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

final class InsumoConsultaRepository
{
    public function __construct(private PDO $pdo) {}
    private function where(array $f,?array $ids): array
    {
        $w=[];$a=[];
        foreach(['codigo','nome'] as $field)if($f[$field]!==''){$w[]="i.$field LIKE ? ESCAPE '!'";$a[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$f[$field]).'%';}
        foreach(['categoria_id','ativo'] as $field)if($f[$field]!==null){$w[]="i.$field=?";$a[]=$f[$field];}
        if($ids!==null){$w[]=$ids?'i.id IN('.implode(',',array_fill(0,count($ids),'?')).')':'1=0';$a=array_merge($a,$ids);}
        return [$w?' WHERE '.implode(' AND ',$w):'',$a];
    }
    private function base(): string
    {
        return 'SELECT i.*,c.nome categoria,u.sigla,u.casas_decimais,CAST(COALESCE(s.saldo,0) AS CHAR) saldo,s.primeiro_movimento FROM insumo i JOIN categoria c ON c.id=i.categoria_id JOIN unidade_medida u ON u.id=i.unidade_medida_id LEFT JOIN (SELECT insumo_id,SUM(sinal*quantidade) saldo,MIN(data_hora_ocorrencia) primeiro_movimento FROM movimentacao WHERE situacao IN (\'CONFIRMADA\',\'ESTORNADA\') GROUP BY insumo_id) s ON s.insumo_id=i.id';
    }
    public function search(array $filters,?array $ids=null,bool $all=false): array
    {
        if(!in_array($filters['ordenar'],['codigo','nome','categoria','ativo','criado_em'],true)||!in_array($filters['direcao'],['ASC','DESC'],true))throw new \InvalidArgumentException('Ordenação inválida.');
        [$where,$args]=$this->where($filters,$ids);$s=$this->pdo->prepare('SELECT COUNT(*) FROM insumo i'.$where);$s->execute($args);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($filters['pagina'],$pages);
        $columns=['codigo'=>'i.codigo','nome'=>'i.nome','categoria'=>'c.nome','ativo'=>'i.ativo','criado_em'=>'i.criado_em'];$column=$columns[$filters['ordenar']];$direction=$filters['direcao'];
        $s=$this->pdo->prepare($this->base().$where.' ORDER BY '.$column.' '.$direction.',i.id'.($all?'':' LIMIT 20 OFFSET '.(($page-1)*20)));$s->execute($args);return ['items'=>$s->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>$pages];
    }
    public function detail(int $id): ?array
    {
        $s=$this->pdo->prepare($this->base().' WHERE i.id=?');$s->execute([$id]);return $s->fetch()?:null;
    }
    public function categories(): array
    {
        // Consulta histórica precisa oferecer também categorias inativas.
        return $this->pdo->query('SELECT id,nome,ativo FROM categoria ORDER BY nome,id')->fetchAll();
    }
    public function versions(string $table,array $ids,bool $lock=false): array
    {
        if(!in_array($table,['insumo_custo','insumo_parametro_reposicao'],true))throw new \InvalidArgumentException('Histórico inválido.');
        if(!$ids)return [];$s=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE insumo_id IN('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY insumo_id,vigencia_inicio,id'.($lock?' FOR UPDATE':''));$s->execute($ids);return $s->fetchAll();
    }
    public function globals(string $now): array
    {
        $s=$this->pdo->prepare('SELECT chave,valor,vigencia_inicio,vigencia_fim FROM parametro_global WHERE chave IN (\'estoque_minimo\',\'dias_seguranca\',\'prazo_reposicao_dias\',\'janela_analise_dias\') AND vigencia_inicio<=? AND (vigencia_fim IS NULL OR vigencia_fim>?) ORDER BY chave,vigencia_inicio,id');$s->execute([$now,$now]);return $s->fetchAll();
    }
    public function consumption(array $ids,string $start,string $end): array
    {
        if(!$ids)return [];
        // CONSUMO líquido de seus estornos e devoluções vinculadas (ERS v0.2 §8.3).
        $s=$this->pdo->prepare("SELECT m.insumo_id,m.sinal,m.quantidade,m.data_hora_ocorrencia,t.codigo tipo,rt.codigo tipo_origem FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id LEFT JOIN movimentacao r ON r.id=m.movimentacao_referencia_id AND r.insumo_id=m.insumo_id LEFT JOIN tipo_movimentacao rt ON rt.id=r.tipo_movimentacao_id LEFT JOIN movimentacao origem ON origem.id=r.movimentacao_referencia_id AND origem.insumo_id=m.insumo_id LEFT JOIN tipo_movimentacao ot ON ot.id=origem.tipo_movimentacao_id WHERE m.insumo_id IN (".implode(',',array_fill(0,count($ids),'?')).") AND m.situacao IN ('CONFIRMADA','ESTORNADA') AND m.data_hora_ocorrencia>=? AND m.data_hora_ocorrencia<=? AND (t.codigo='CONSUMO' OR (t.codigo='DEVOLUCAO' AND (rt.codigo='CONSUMO' OR (m.eh_estorno=1 AND rt.codigo='DEVOLUCAO' AND ot.codigo='CONSUMO'))))");$s->execute(array_merge($ids,[$start,$end]));return $s->fetchAll();
    }
    public function recent(int $id,?int $onlyActor,bool $money): array
    {
        $s=$this->pdo->prepare('SELECT m.id,m.quantidade,m.sinal,m.situacao,m.data_hora_ocorrencia,m.usuario_id,t.codigo tipo'.($money?',m.custo_unitario':'').' FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.insumo_id=?'.($onlyActor===null?'':' AND m.usuario_id=?').' ORDER BY m.data_hora_ocorrencia DESC,m.id DESC LIMIT 10');$s->execute($onlyActor===null?[$id]:[$id,$onlyActor]);return $s->fetchAll();
    }
}
