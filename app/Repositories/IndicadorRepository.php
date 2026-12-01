<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
final class IndicadorRepository
{
    public function __construct(private PDO $pdo){}
    public function rows(string $sql,array $args=[]): array {$s=$this->pdo->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);}
    public function items(array $f): array
    {
        $w=['i.ativo=1'];$a=[];foreach(['insumo_id'=>'i.id','categoria_id'=>'i.categoria_id'] as $key=>$col)if($f[$key]!==null){$w[]=$col.'=?';$a[]=$f[$key];}
        return $this->rows('SELECT i.id,i.codigo,i.nome,i.categoria_id,i.criado_em,u.sigla,u.casas_decimais,c.nome categoria FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id JOIN categoria c ON c.id=i.categoria_id WHERE '.implode(' AND ',$w).' ORDER BY i.nome,i.id LIMIT 5001',$a);
    }
    public function balances(string $cut): array
    {
        $out=[];foreach($this->rows("SELECT insumo_id,CAST(SUM(sinal*quantidade) AS CHAR) saldo,MIN(data_hora_ocorrencia) primeiro_movimento FROM movimentacao WHERE situacao IN ('CONFIRMADA','ESTORNADA') AND data_hora_ocorrencia<? GROUP BY insumo_id",[$cut]) as $r)$out[$r['insumo_id']]=$r;return $out;
    }
    public function movements(string $start,string $end,array $ids=[]): array
    {
        if(!$ids)return [];
        return $this->rows("SELECT m.id,m.insumo_id,m.quantidade,m.sinal,m.usuario_id,m.data_hora_ocorrencia,m.data_hora_registro,m.situacao,m.eh_estorno,t.codigo tipo,r.tipo_movimentacao_id referencia_tipo_id,rt.codigo tipo_referencia,ot.codigo tipo_original FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id LEFT JOIN movimentacao r ON r.id=m.movimentacao_referencia_id LEFT JOIN tipo_movimentacao rt ON rt.id=r.tipo_movimentacao_id LEFT JOIN movimentacao o ON o.id=r.movimentacao_referencia_id LEFT JOIN tipo_movimentacao ot ON ot.id=o.tipo_movimentacao_id WHERE m.situacao IN ('CONFIRMADA','ESTORNADA') AND m.insumo_id IN (".implode(',',array_fill(0,count($ids),'?')).") AND m.data_hora_ocorrencia>=? AND m.data_hora_ocorrencia<? ORDER BY m.data_hora_ocorrencia,m.id LIMIT 50001",array_merge($ids,[$start,$end]));
    }
    public function pending(): array
    {
        return [
            'divergencias'=>$this->rows("SELECT d.id,ii.insumo_id,d.inventario_item_id,d.situacao_tratamento FROM divergencia d JOIN inventario_item ii ON ii.id=d.inventario_item_id WHERE d.classificacao_tolerancia='FORA' AND (d.situacao_tratamento IS NULL OR d.situacao_tratamento<>'TRATADA') LIMIT 5001"),
            'ajustes'=>$this->rows("SELECT id,insumo_id,data_hora_solicitacao FROM solicitacao_ajuste WHERE situacao='PENDENTE' LIMIT 5001"),
            'inventarios'=>$this->rows("SELECT id,criado_em FROM inventario WHERE situacao IN ('ABERTO','EM_CONTAGEM') LIMIT 5001"),
            'producoes'=>$this->rows("SELECT id,pendencias_calculo FROM registro_producao WHERE situacao='CONFIRMADO' AND pendencias_calculo IS NOT NULL AND pendencias_calculo<>'[]' LIMIT 5001"),
            'importacoes'=>$this->rows("SELECT f.id,f.data_hora FROM importacao f WHERE f.situacao='FALHA' AND NOT EXISTS(SELECT 1 FROM importacao c WHERE c.hash_arquivo=f.hash_arquivo AND c.tipo=f.tipo AND c.situacao='CONFIRMADA' AND c.id>f.id) LIMIT 5001")
        ];
    }
    public function alertCounts(array $types): array
    {
        if(!$types)return [];return $this->rows("SELECT situacao,COUNT(*) total FROM alerta WHERE tipo IN (".implode(',',array_fill(0,count($types),'?')).") GROUP BY situacao",$types);
    }
    public function alerts(array $types,string $status,int $offset): array
    {
        if(!$types)return [];$where="a.tipo IN (".implode(',',array_fill(0,count($types),'?')).")";$args=$types;if($status!==''){$where.=' AND a.situacao=?';$args[]=$status;}
        return $this->rows("SELECT a.*,i.codigo,i.nome FROM alerta a LEFT JOIN insumo i ON i.id=a.insumo_id WHERE ".$where." ORDER BY CASE a.situacao WHEN 'ATIVO' THEN 0 WHEN 'RECONHECIDO' THEN 1 ELSE 2 END,CASE a.tipo WHEN 'RUPTURA' THEN 0 WHEN 'ESTOQUE_CRITICO' THEN 1 WHEN 'PONTO_PEDIDO' THEN 2 ELSE 3 END,a.data_hora_inicio DESC,a.id DESC LIMIT 25 OFFSET ".max(0,$offset),$args);
    }
}
