<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{ConsumoRepository,MovimentacaoRepository,AuditoriaRepository};
use PDO;

/** Coordenado por ProducaoService::atomic; não abre transação aninhada. */
final class CalculoConsumoService
{
    private ConsumoRepository $repo;
    public function __construct(private PDO $pdo,private array $policy){$this->repo=new ConsumoRepository($pdo);}
    public function reverse(int $actor,int $production,string $reason): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Transação M5 obrigatória.');
        foreach($this->repo->rows('SELECT m.id FROM movimentacao m JOIN calculo_consumo c ON c.id=m.calculo_consumo_id WHERE c.registro_producao_id=? ORDER BY m.insumo_id,m.id',[$production]) as $m)(new MovimentacaoService($this->pdo,$this->policy))->reverseCalculatedConsumption($actor,(int)$m['id'],$reason,gmdate('Y-m-d H:i:s'));
        foreach($this->repo->calculations($production) as $c)if($c['situacao']!=='SUBSTITUIDO')$this->repo->execute("UPDATE calculo_consumo SET situacao='SUBSTITUIDO' WHERE id=?",[$c['id']]);
    }
    public function confirm(int $actor,array $r): array
    {
        if($r['situacao']!=='REGISTRADO')throw new ConflitoEdicaoException('A produção não pode ser confirmada novamente.');
        return $this->process($actor,$r,false);
    }
    public function reanalyze(int $actor,array $r): array
    {
        if($r['situacao']!=='CONFIRMADO'||$r['pendencias_calculo']===null||$r['pendencias_calculo']==='[]')throw new ConflitoEdicaoException('Não há consumo pendente para reanalisar.');
        return $this->process($actor,$r,true);
    }
    private function process(int $actor,array $r,bool $reanalysis): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Transação M5 obrigatória.');$id=(int)$r['id'];$now=gmdate('Y-m-d H:i:s');$audit=new AuditoriaRepository($this->pdo);
        if($r['politica_snapshot']===null)throw new \InvalidArgumentException('Produção legada sem política. Revisão autorizada necessária.');
        $previous=$r['registro_anterior_id']===null?null:$this->repo->production((int)$r['registro_anterior_id'],true);
        if($previous&&$previous['situacao']!=='CONFIRMADO')throw new ConflitoEdicaoException('A versão corrigida já não está ativa.');
        $existing=[];foreach($this->repo->calculations($id) as $c)if($c['situacao']!=='SUBSTITUIDO')$existing[(int)$c['insumo_id']]=$c;
        $pending=[];$plans=[];$credits=[];$stocks=[];
        if($previous)foreach($this->repo->rows("SELECT m.insumo_id,m.quantidade,m.id FROM movimentacao m JOIN calculo_consumo c ON c.id=m.calculo_consumo_id WHERE c.registro_producao_id=? AND m.situacao='CONFIRMADA'",[$previous['id']]) as $m){if((new MovimentacaoRepository($this->pdo))->returns((int)$m['id']))throw new \InvalidArgumentException('Correção aguarda estorno autorizado das devoluções vinculadas.');$credits[(int)$m['insumo_id']]=$m['quantidade'];}
        foreach($this->repo->productionItems() as $item){$iid=(int)$item['id'];$stocks[$iid]=(new MovimentacaoRepository($this->pdo))->state($iid);$parameter=$this->repo->current($iid,$r['data_processamento']);
            if(isset($existing[$iid])){$c=$existing[$iid];$photo=json_decode($c['fotografia'],true,32,JSON_THROW_ON_ERROR);if((int)$photo['unidade_id']!==(int)$stocks[$iid]['unit']['id']||(int)$photo['precisao']!==(int)$item['casas_decimais'])throw new \InvalidArgumentException('Unidade mudou após o cálculo pendente. Revisão necessária.');$plans[$iid]=$c;}
            elseif(!$parameter){$pending[]=['insumo_id'=>$iid,'codigo'=>$item['codigo'],'motivo'=>'Parâmetro vigente ausente'];continue;}
            else{
                try{$result=CalculadoraConsumo::calculate($r,$parameter,(int)$item['casas_decimais']);}catch(\InvalidArgumentException $e){$pending[]=['insumo_id'=>$iid,'codigo'=>$item['codigo'],'motivo'=>$e->getMessage()];continue;}
                $photo=$result+['producao'=>array_intersect_key($r,array_flip(['id','versao','data_processamento','quantidade_aves','peso_medio','peso_total','base_peso'])),'parametro'=>$parameter,'politica'=>json_decode($r['politica_snapshot'],true,32,JSON_THROW_ON_ERROR),'unidade_id'=>$stocks[$iid]['unit']['id'],'unidade'=>$item['sigla'],'codigo'=>$item['codigo']];
                $old=$previous?$this->repo->rows('SELECT id FROM calculo_consumo WHERE registro_producao_id=? AND insumo_id=? ORDER BY versao DESC LIMIT 1',[$previous['id'],$iid]):[];
                $cid=$this->repo->insert('calculo_consumo',['registro_producao_id'=>$id,'insumo_id'=>$iid,'parametro_consumo_id'=>$parameter['id'],'versao'=>1,'calculo_anterior_id'=>$old?$old[0]['id']:null,'resultado'=>$result['resultado'],'situacao'=>'PENDENTE_ANALISE','data_hora_calculo'=>$now,'fotografia'=>json_encode($photo,JSON_THROW_ON_ERROR)]);$plans[$iid]=['id'=>$cid,'resultado'=>$result['resultado'],'situacao'=>'PENDENTE_ANALISE'];
                $audit->domainChanged($actor,$id,'CONSUMO_CALCULADO','registro_producao',null,['calculo_consumo_id'=>$cid,'insumo_id'=>$iid,'resultado'=>$result['resultado'],'modelo'=>$result['modelo'],'parametro_consumo_id'=>$parameter['id']],$now);
            }
            $available=DecimalEstoque::add(DecimalEstoque::scaled($stocks[$iid]['saldo']),DecimalEstoque::scaled($credits[$iid]??'0'));
            if(DecimalEstoque::cmp($available,DecimalEstoque::scaled($plans[$iid]['resultado']))<0)$pending[]=['insumo_id'=>$iid,'codigo'=>$item['codigo'],'motivo'=>'Saldo insuficiente','necessario'=>$plans[$iid]['resultado'],'disponivel'=>DecimalEstoque::format($available)];
        }
        foreach($existing as $iid=>$c)if(!isset($stocks[$iid]))$pending[]=['insumo_id'=>$iid,'motivo'=>'Insumo/unidade de cálculo pendente ficou indisponível; revisão autorizada necessária'];
        foreach($credits as $iid=>$quantity)if(!isset($stocks[$iid]))$pending[]=['insumo_id'=>$iid,'motivo'=>'Versão anterior usa insumo indisponível; revisão autorizada necessária'];
        if(!$stocks)$pending[]=['motivo'=>'Nenhum insumo ativo vinculado a parâmetro de consumo'];
        // A decisão é preservada mesmo quando D16 mantém todos os cálculos sem baixa.
        $serialized=json_encode($pending,JSON_THROW_ON_ERROR);
        if(!$reanalysis){
            if($this->repo->markProductionConfirmed($id,$actor,$now,$serialized)!==1)throw new ConflitoEdicaoException('A produção já foi confirmada por outra solicitação. Atualize a página.');
            $audit->domainChanged($actor,$id,'PRODUCAO_CONFIRMADA','registro_producao',null,['situacao'=>'CONFIRMADO','registro_producao_id'=>$id,'versao'=>$r['versao']],$now);
        }else{
            $this->repo->execute('UPDATE registro_producao SET pendencias_calculo=? WHERE id=?',[$serialized,$id]);
            $audit->domainChanged($actor,$id,'CONSUMO_REANALISADO','registro_producao',null,['situacao'=>'CONFIRMADO','registro_producao_id'=>$id,'versao'=>$r['versao']],$now);
        }
        if($pending){$audit->domainChanged($actor,$id,'CONSUMO_PENDENTE','registro_producao',null,['situacao'=>'PENDENTE_ANALISE','pendencias'=>$pending],$now);return ['pending'=>true,'id'=>$id];}
        if($previous){$this->reverse($actor,(int)$previous['id'],'Correção confirmada pela produção #'.$id);$this->repo->execute("UPDATE registro_producao SET situacao='SUBSTITUIDO' WHERE id=?",[$previous['id']]);}
        foreach($plans as $c){if($c['situacao']!=='GERADO')$this->repo->execute("UPDATE calculo_consumo SET situacao='GERADO' WHERE id=?",[$c['id']]);(new MovimentacaoService($this->pdo,$this->policy))->calculatedConsumption($actor,(int)$c['id'],$now);}
        return ['pending'=>false,'id'=>$id];
    }
}
