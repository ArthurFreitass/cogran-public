<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
use Cogran\Services\{DadosConsumo,DadosInsumo};

/** Contagens antes de carregar coleções sem paginação dos serviços de origem. */
final class ExportacaoRepository
{
    public function __construct(private PDO $pdo) {}
    private function count(string $sql,array $args=[]): int {$q=$this->pdo->prepare($sql);$q->execute($args);return (int)$q->fetchColumn();}
    public function bound(string $source,array $in,int $limit): void
    {
        $total=0;
        if($source==='CONSUMO'){
            $item=DadosInsumo::integer($in['insumo_id']??null,1,4294967295);$start=DadosConsumo::date($in['data_inicio']??null);$end=DadosConsumo::date($in['data_fim']??null);
            $w=['c.insumo_id=?','r.data_processamento>=?','r.data_processamento<=?',"r.situacao='CONFIRMADO'","c.situacao='GERADO'"];$a=[$item,$start,$end];
            if(($in['lote_producao_id']??'')!==''){$w[]='r.lote_producao_id=?';$a[]=DadosInsumo::integer($in['lote_producao_id'],1,4294967295);}
            foreach(['peso_min'=>'>=','peso_max'=>'<'] as $k=>$op)if(($in[$k]??'')!==''){$w[]='r.peso_medio'.$op.'?';$a[]=DadosConsumo::number($in[$k],3,5);}
            $total=1+$this->count('SELECT COUNT(*) FROM calculo_consumo c JOIN registro_producao r ON r.id=c.registro_producao_id WHERE '.implode(' AND ',$w),$a);
            $total+=$this->count('SELECT COUNT(*) FROM consumo_efetivo WHERE insumo_id=? AND periodo_inicio>=? AND periodo_fim<=?',[$item,$start,$end]);
        }elseif($source==='INVENTARIO'){
            $id=DadosInsumo::integer($in['id']??null,1,4294967295);$total=$this->count('SELECT COUNT(*) FROM inventario_item WHERE inventario_id=?',[$id])+$this->count('SELECT COUNT(*) FROM contagem_fisica c JOIN inventario_item i ON i.id=c.inventario_item_id WHERE i.inventario_id=?',[$id]);
        }elseif($source==='PARAMETROS'){
            $id=DadosInsumo::integer($in['id']??null,1,4294967295);$total=$this->count('SELECT COUNT(*) FROM parametro_consumo WHERE insumo_id=?',[$id])+$this->count('SELECT COUNT(*) FROM calculo_consumo WHERE insumo_id=?',[$id])+$this->count('SELECT COUNT(*) FROM parametro_consumo_faixa f JOIN parametro_consumo p ON p.id=f.parametro_consumo_id WHERE p.insumo_id=?',[$id]);
        }elseif($source==='ESTOQUE'&&($in['nivel']??'')!==''){
            $w=[];$a=[];foreach(['codigo','nome'] as $k)if(($in[$k]??'')!==''){$w[]=$k." LIKE ? ESCAPE '!'";$a[]='%'.str_replace(['!','%','_'],['!!','!%','!_'],DadosInsumo::text($in,$k,$k==='codigo'?30:150)).'%';}
            foreach(['categoria_id','ativo'] as $k)if(($in[$k]??'')!==''){$w[]=$k.'=?';$a[]=DadosInsumo::integer($in[$k],$k==='ativo'?0:1,$k==='ativo'?1:4294967295);}
            $total=$this->count('SELECT COUNT(*) FROM insumo'.($w?' WHERE '.implode(' AND ',$w):''),$a);
        }
        if($total>$limit)throw new \InvalidArgumentException('Recorte acima do limite síncrono. Restrinja os filtros; nenhum arquivo parcial será gerado.');
    }
}
