<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
final class HistoricoMovimentacaoRepository
{
    public function __construct(private PDO $pdo){}
    private function projection(bool $money): string
    {
        return "SELECT m.id,m.insumo_id,m.tipo_movimentacao_id,m.motivo_movimentacao_id,m.quantidade,m.sinal,m.data_hora_ocorrencia,m.data_hora_registro,m.usuario_id,m.documento_referencia,m.fornecedor,m.justificativa,m.origem_registro,m.situacao,m.eh_estorno,m.movimentacao_referencia_id,m.saldo_anterior,m.saldo_posterior,m.importacao_id,m.calculo_consumo_id,m.solicitacao_ajuste_id,t.codigo tipo,mm.nome motivo,i.codigo,i.nome,u.sigla".($money?',m.custo_unitario':'')." FROM movimentacao m JOIN insumo i ON i.id=m.insumo_id JOIN unidade_medida u ON u.id=i.unidade_medida_id JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id LEFT JOIN motivo_movimentacao mm ON mm.id=m.motivo_movimentacao_id";
    }
    public function search(array $f,bool $money): array
    {
        $where=[];$args=[];
        foreach(['insumo_id'=>'m.insumo_id','categoria_id'=>'i.categoria_id','usuario_id'=>'m.usuario_id','tipo'=>'t.codigo','origem'=>'m.origem_registro','situacao'=>'m.situacao'] as $key=>$column)if($f[$key]!==null){$where[]=$column.'=?';$args[]=$f[$key];}
        foreach(['inicio'=>'>=','fim'=>'<'] as $key=>$op)if($f[$key]!==null){$where[]='m.data_hora_ocorrencia'.$op.'?';$args[]=$f[$key];}
        if($f['documento']!==''){$where[]="m.documento_referencia LIKE ? ESCAPE '!'";$args[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],$f['documento']).'%';}
        $where=$where?' WHERE '.implode(' AND ',$where):'';
        $from=' FROM movimentacao m JOIN insumo i ON i.id=m.insumo_id JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id';
        $s=$this->pdo->prepare('SELECT COUNT(*)'.$from.$where);$s->execute($args);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($f['pagina'],$pages);
        $s=$this->pdo->prepare($this->projection($money).$where.' ORDER BY m.data_hora_ocorrencia DESC,m.id DESC LIMIT 20 OFFSET '.(($page-1)*20));$s->execute($args);
        return ['items'=>$s->fetchAll(),'total'=>$total,'pages'=>$pages,'page'=>$page];
    }
    public function detail(int $id,?int $actor,bool $money): ?array
    {
        $s=$this->pdo->prepare($this->projection($money).' WHERE m.id=?'.($actor!==null?' AND m.usuario_id=?':''));$s->execute($actor===null?[$id]:[$id,$actor]);return $s->fetch()?:null;
    }
    public function related(int $id,?int $actor): array
    {
        $s=$this->pdo->prepare('SELECT id,usuario_id,eh_estorno,situacao FROM movimentacao WHERE movimentacao_referencia_id=?'.($actor!==null?' AND usuario_id=?':'').' ORDER BY id');$s->execute($actor===null?[$id]:[$id,$actor]);return $s->fetchAll();
    }
    public function production(?int $calculation): ?array
    {
        if($calculation===null)return null;
        $s=$this->pdo->prepare('SELECT c.id calculo_id,c.registro_producao_id,c.parametro_consumo_id,c.versao,r.lote_producao_id FROM calculo_consumo c JOIN registro_producao r ON r.id=c.registro_producao_id WHERE c.id=?');$s->execute([$calculation]);return $s->fetch()?:null;
    }
    public function inventory(?int $adjustment): ?array
    {
        if($adjustment===null)return null;
        $s=$this->pdo->prepare('SELECT s.id ajuste_id,d.id divergencia_id,ii.inventario_id FROM solicitacao_ajuste s LEFT JOIN divergencia d ON d.id=s.divergencia_id LEFT JOIN inventario_item ii ON ii.id=d.inventario_item_id WHERE s.id=?');$s->execute([$adjustment]);return $s->fetch()?:null;
    }
}
