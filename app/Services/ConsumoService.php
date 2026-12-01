<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\ConsumoRepository;
use PDO;

final class ConsumoService extends ServicoM2
{
    private ConsumoRepository $repo;
    public function __construct(PDO $pdo,array $policy){parent::__construct($pdo,$policy);$this->repo=new ConsumoRepository($pdo);$this->repo->assertSchema();}
    public function form(int $actor,string $key): array
    {
        return $this->atomic($actor,'configurar_parametros_consumo',fn():array=>['items'=>$this->repo->items(),'inventories'=>$this->repo->rows("SELECT id,tipo,data_hora_corte FROM inventario WHERE situacao='ENCERRADO' ORDER BY data_hora_corte,id"),'version'=>$this->version($actor,$key,['RF035'])]);
    }
    private function cut(int $inventory,int $item): array
    {
        $r=$this->repo->rows("SELECT it.*,v.data_hora_corte,c.quantidade quantidade_fisica FROM inventario_item it JOIN inventario v ON v.id=it.inventario_id JOIN divergencia d ON d.inventario_item_id=it.id JOIN contagem_fisica c ON c.id=d.contagem_referencia_id AND c.inventario_item_id=it.id WHERE v.id=? AND it.insumo_id=? AND v.situacao='ENCERRADO'",[$inventory,$item]);
        if(!$r)throw new \InvalidArgumentException('Corte encerrado com contagem histórica não disponível para o insumo.');return $r[0];
    }
    public function save(int $actor,array $in,string $key): int
    {
        LoteImportacao::assertWritable($this->pdo);
        return $this->atomic($actor,'configurar_parametros_consumo',function()use($actor,$in,$key):array{
            DadosInsumo::fields($in,['_versao','insumo_id','fonte','periodo_inicio','periodo_fim','lote_producao_id','quantidade','inventario_inicial_id','inventario_final_id','confirmar']);$this->checkVersion($actor,$key,['RF035'],$in);if(($in['confirmar']??'')!=='1')throw new \InvalidArgumentException('Confirme a fonte e os dados do consumo efetivo.');
            $itemId=DadosInsumo::integer($in['insumo_id']??null,1,4294967295);$item=$this->repo->item($itemId);$source=DadosInventario::choice($in['fonte']??null,['INFORMADO_DIRETO','APURADO_INVENTARIO']);$initial=null;$final=null;$lot=null;$photo=['politica'=>require dirname(__DIR__,2).'/config/consumo.php'];
            if($source==='INFORMADO_DIRETO'){
                $start=DadosConsumo::date($in['periodo_inicio']??null);$end=DadosConsumo::date($in['periodo_fim']??null);if($start>$end||$end>DadosConsumo::today())throw new \InvalidArgumentException('Período inválido ou futuro.');
                $quantity=DadosConsumo::number($in['quantidade']??null,(int)$item['casas_decimais'],11);$quantity=DecimalConsumo::round(DecimalConsumo::scaled($quantity),6,4);
                if(($in['lote_producao_id']??'')!==''){$lot=DadosInsumo::integer($in['lote_producao_id'],1,4294967295);if(!$this->repo->rows('SELECT id FROM lote_producao WHERE id=?',[$lot]))throw new \InvalidArgumentException('Lote não encontrado.');}
            }else{
                $initial=DadosInsumo::integer($in['inventario_inicial_id']??null,1,4294967295);$final=DadosInsumo::integer($in['inventario_final_id']??null,1,4294967295);$a=$this->cut($initial,$itemId);$b=$this->cut($final,$itemId);
                $previous=$this->repo->rows("SELECT v.id FROM inventario v JOIN inventario_item it ON it.inventario_id=v.id WHERE it.insumo_id=? AND v.situacao='ENCERRADO' AND (v.data_hora_corte<? OR (v.data_hora_corte=? AND v.id<?)) ORDER BY v.data_hora_corte DESC,v.id DESC LIMIT 1",[$itemId,$b['data_hora_corte'],$b['data_hora_corte'],$final]);
                if(!$previous||(int)$previous[0]['id']!==$initial||$initial===$final)throw new \InvalidArgumentException('Escolha cortes encerrados consecutivos deste insumo.');
                if($a['movimento_corte_id']===null||$b['movimento_corte_id']===null)throw new \InvalidArgumentException('Corte legado sem âncora; não é possível reconstruir o intervalo.');
                $start=substr($a['data_hora_corte'],0,10);$end=substr($b['data_hora_corte'],0,10);
                if($this->repo->rows("SELECT id FROM solicitacao_ajuste WHERE insumo_id=? AND situacao='PENDENTE'",[$itemId])||$this->repo->rows("SELECT id FROM registro_producao WHERE data_processamento>=? AND data_processamento<=? AND situacao='CONFIRMADO' AND pendencias_calculo IS NOT NULL AND pendencias_calculo<>'[]'",[$start,$end]))throw new \InvalidArgumentException('Há pendências de análise; resolva-as antes da apuração.');
                $movements=$this->repo->rows("SELECT m.id,m.quantidade,m.sinal,t.codigo tipo FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.insumo_id=? AND m.id>? AND m.id<=? AND t.codigo IN('ENTRADA','DEVOLUCAO','SAIDA','PERDA') ORDER BY m.id",[$itemId,$a['movimento_corte_id'],$b['movimento_corte_id']]);
                $sum=DecimalEstoque::add(DecimalEstoque::scaled($a['quantidade_fisica']),'-'.DecimalEstoque::scaled($b['quantidade_fisica']));foreach($movements as $m)$sum=DecimalEstoque::add($sum,((int)$m['sinal']<0?'-':'').DecimalEstoque::scaled($m['quantidade']));
                if(DecimalEstoque::cmp($sum,'0')<0)throw new \InvalidArgumentException('Apuração negativa indica dados inconsistentes; não será transformada em zero.');$quantity=DecimalEstoque::format($sum);
                $photo+=['inicio_utc'=>$a['data_hora_corte'],'fim_utc'=>$b['data_hora_corte'],'contagem_inicial'=>$a['quantidade_fisica'],'contagem_final'=>$b['quantidade_fisica'],'ancora_inicial'=>$a['movimento_corte_id'],'ancora_final'=>$b['movimento_corte_id'],'movimentos'=>$movements,'aviso'=>'Absorve perdas e erros não registrados'];
            }
            // Mesmo lock administrativo de todo o domínio: inclusive quando a busca encontra zero linhas.
            $existing=$this->repo->rows('SELECT periodo_inicio,periodo_fim,fotografia FROM consumo_efetivo WHERE insumo_id=? AND fonte=? FOR UPDATE',[$itemId,$source]);
            foreach($existing as $row){$overlap=$row['periodo_inicio']<=$end&&$row['periodo_fim']>=$start;if($source==='APURADO_INVENTARIO'&&$row['fotografia']!==null){$old=json_decode($row['fotografia'],true,32,JSON_THROW_ON_ERROR);if(isset($old['inicio_utc'],$old['fim_utc']))$overlap=$old['inicio_utc']<$photo['fim_utc']&&$old['fim_utc']>$photo['inicio_utc'];}if($overlap)throw new ConflitoEdicaoException('Já existe consumo da mesma fonte em período sobreposto para este insumo.');}
            $id=$this->repo->insert('consumo_efetivo',['insumo_id'=>$itemId,'fonte'=>$source,'periodo_inicio'=>$start,'periodo_fim'=>$end,'lote_producao_id'=>$lot,'quantidade'=>$quantity,'inventario_inicial_id'=>$initial,'inventario_final_id'=>$final,'usuario_id'=>$actor,'data_hora_registro'=>gmdate('Y-m-d H:i:s'),'importacao_id'=>LoteImportacao::id($this->pdo),'fotografia'=>json_encode($photo+['unidade'=>$item['sigla'],'precisao'=>$item['casas_decimais']],JSON_THROW_ON_ERROR)]);
            $this->audit->domainChanged($actor,$id,'CONSUMO_EFETIVO_REGISTRADO','consumo_efetivo',null,['insumo_id'=>$itemId,'fonte'=>$source,'periodo_inicio'=>$start,'periodo_fim'=>$end,'quantidade'=>$quantity],gmdate('Y-m-d H:i:s'));return ['id'=>$id];
        })['id'];
    }
    public function compare(int $actor,array $in): array
    {
        return $this->atomic($actor,'consultar_consumo',function()use($actor,$in):array{
            DadosInsumo::fields($in,['insumo_id','fonte','data_inicio','data_fim','lote_producao_id','peso_min','peso_max','limite_percentual','minimo_lotes']);
            $id=DadosInsumo::integer($in['insumo_id']??null,1,4294967295);$item=$this->repo->item($id,false);$source=DadosInventario::choice($in['fonte']??null,['INFORMADO_DIRETO','APURADO_INVENTARIO']);$start=DadosConsumo::date($in['data_inicio']??null);$end=DadosConsumo::date($in['data_fim']??null);if($start>$end||$end>DadosConsumo::today())throw new \InvalidArgumentException('Período inválido.');
            $lot=($in['lote_producao_id']??'')===''?null:DadosInsumo::integer($in['lote_producao_id'],1,4294967295);$lo=($in['peso_min']??'')===''?null:DadosConsumo::number($in['peso_min'],3,5);$hi=($in['peso_max']??'')===''?null:DadosConsumo::number($in['peso_max'],3,5);
            $where='c.insumo_id=? AND r.data_processamento>=? AND r.data_processamento<=? AND r.situacao=\'CONFIRMADO\' AND c.situacao=\'GERADO\'';$args=[$id,$start,$end];if($lot!==null){$where.=' AND r.lote_producao_id=?';$args[]=$lot;}if($lo!==null){$where.=' AND r.peso_medio>=?';$args[]=$lo;}if($hi!==null){$where.=' AND r.peso_medio<?';$args[]=$hi;}
            $calculations=$this->repo->rows('SELECT c.*,r.quantidade_aves,r.peso_total,r.peso_medio,r.data_processamento,r.lote_producao_id FROM calculo_consumo c JOIN registro_producao r ON r.id=c.registro_producao_id WHERE '.$where.' ORDER BY r.data_processamento,c.id',$args);$estimated='0';$qp='0';$pt='0';$lots=[];
            foreach($calculations as $c){$estimated=DecimalEstoque::add($estimated,DecimalEstoque::scaled($c['resultado']));$qp=DecimalEstoque::add($qp,DecimalConsumo::scaled((string)$c['quantidade_aves']));$pt=DecimalEstoque::add($pt,DecimalConsumo::scaled($c['peso_total']??'0'));$lots[(int)$c['lote_producao_id']]=true;}
            $effectiveRows=$this->repo->rows('SELECT * FROM consumo_efetivo WHERE insumo_id=? AND fonte=? AND periodo_inicio>=? AND periodo_fim<=? ORDER BY periodo_inicio,id',[$id,$source,$start,$end]);$effective=null;$warning=null;
            if($lo!==null||$hi!==null){$warning='Não há rateio de consumo efetivo por faixa de peso. Efetivo não comparável neste filtro.';$effectiveRows=[];}
            if($lot!==null){if($source==='APURADO_INVENTARIO'){$effectiveRows=[];$warning='Apuração por inventário não possui rateio por lote.';}else $effectiveRows=array_values(array_filter($effectiveRows,static fn($r)=>$r['lote_producao_id']!==null&&(int)$r['lote_producao_id']===$lot));}
            // Evitar comparar CE de um período amplo a CEf de apenas uma fração.
            $compatible=count($effectiveRows)===1&&$effectiveRows[0]['periodo_inicio']===$start&&$effectiveRows[0]['periodo_fim']===$end;
            if($compatible)$effective=$effectiveRows[0]['quantidade'];elseif($effectiveRows)$warning='Existem efetivos com recortes diferentes. Selecione um período exato; não há agregação/rateio presumido.';
            $ce=$calculations?DecimalEstoque::format($estimated):null;$delta=$ce!==null&&$effective!==null?DecimalEstoque::format(DecimalEstoque::add(DecimalEstoque::scaled($effective),'-'.$estimated)):null;
            $percent=$delta===null||$ce==='0.0000'?null:DecimalConsumo::product(DecimalConsumo::divide($delta,$ce,6)??'0','100',1);$threshold=($in['limite_percentual']??'')===''?null:DadosConsumo::number($in['limite_percentual'],2,5);
            $highlight=$threshold!==null&&$percent!==null&&DecimalEstoque::cmp(DecimalConsumo::scaled(ltrim($percent,'-')),DecimalConsumo::scaled($threshold))>0;
            return ['item'=>$item,'estimated'=>$ce,'effective'=>$effective,'delta'=>$delta,'percent'=>$percent,'calculations'=>$calculations,'effectiveRows'=>$effectiveRows,'warning'=>$warning,'input'=>$in,'threshold'=>$threshold,'highlight'=>$highlight,'qp'=>DecimalConsumo::format($qp),'pt'=>DecimalConsumo::format($pt),'lotCount'=>count($lots),'source'=>$source];
        },'CONSUMO');
    }
    public function review(int $actor,array $in): array
    {
        $p=(new \Cogran\Repositories\CargoPermissaoRepository($this->pdo))->forUser($actor);if(!AutorizacaoService::allows($p,'configurar_parametros_consumo'))throw new \DomainException('Revisão de parâmetros não autorizada.');$out=$this->compare($actor,$in);
        $minimum=DadosInsumo::integer($in['minimo_lotes']??null,1,1000000);$models=[];foreach($out['calculations'] as $c){$photo=json_decode($c['fotografia'],true,32,JSON_THROW_ON_ERROR);$models[$photo['modelo']]=true;}
        $model=count($models)===1?array_key_first($models):null;$base=$model==='A'||$model==='C'?$out['qp']:($model==='B'?$out['pt']:null);
        $current=$this->repo->parameters((int)$in['insumo_id']);$current=array_values(array_filter($current,static fn($p)=>$p['vigencia_inicio']<=$in['data_fim']&&($p['vigencia_fim']===null||$p['vigencia_fim']>=$in['data_fim'])));
        $out['currentFactor']=count($current)===1?$current[0]['fator']:null;$out['implicitFactor']=$out['effective']!==null&&$base!==null?DecimalConsumo::divide($out['effective'],$base,6):null;$out['lowConfidence']=$out['lotCount']<$minimum;$out['minimumLots']=$minimum;$out['model']=$model;return $out;
    }
}
