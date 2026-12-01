<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\ConsumoRepository;
use PDO;

final class ProducaoService extends ServicoM2
{
    private ConsumoRepository $repo;
    public function __construct(PDO $pdo,array $policy){parent::__construct($pdo,$policy);$this->repo=new ConsumoRepository($pdo);$this->repo->assertSchema();}
    private function confirmationState(array $r): array
    {
        if(in_array($r['situacao'],['SUBSTITUIDO','ANULADO'],true))return [];
        $state=[];foreach($this->repo->productionItems() as $item)$state[]=['item'=>$item,'parameter'=>$this->repo->current((int)$item['id'],$r['data_processamento'])];return $state;
    }
    public function form(int $actor,string $key): array {return $this->atomic($actor,'registrar_producao',fn():array=>['version'=>$this->version($actor,$key,['RF031'])]);}
    public function save(int $actor,array $in,string $key,?int $previous=null): int
    {
        return $this->atomic($actor,'registrar_producao',function()use($actor,$in,$key,$previous):array{
            DadosInsumo::fields($in,['_versao','identificacao','data_processamento','quantidade_aves','peso_medio','base_peso','peso_total','observacao','adicionais','tolerancia_peso_percentual','motivo_correcao']);
            $old=$previous===null?null:$this->repo->production($previous,true);$this->checkVersion($actor,$key,$old===null?['RF031']:['RF032-CORRECAO',$old],$in);$data=DadosConsumo::production($in);$now=gmdate('Y-m-d H:i:s');
            if($old&&(($old['registro_anterior_id']!==null&&$old['pendencias_calculo']!=='[]')||$this->repo->rows("SELECT id FROM registro_producao WHERE registro_anterior_id=? AND situacao='CONFIRMADO' AND pendencias_calculo<>'[]'",[$old['id']])))throw new ConflitoEdicaoException('Há correção pendente de consumo. Regularize/reanalise ou anule a proposta antes de criar outra.');
            if($old){if($old['situacao']!=='CONFIRMADO')throw new ConflitoEdicaoException('Somente produção confirmada pode receber proposta de correção.');if($this->repo->rows("SELECT id FROM registro_producao WHERE lote_producao_id=? AND situacao='REGISTRADO'",[$old['lote_producao_id']]))throw new ConflitoEdicaoException('Já existe proposta pendente.');$reason=DadosInventario::note($in,'motivo_correcao',1000,true);$lot=(int)$old['lote_producao_id'];$v=(int)$this->repo->rows('SELECT MAX(versao) v FROM registro_producao WHERE lote_producao_id=?',[$lot])[0]['v']+1;}
            else{$name=DadosInsumo::text($in,'identificacao',40,true);$lot=$this->repo->insert('lote_producao',['identificacao'=>$name,'criado_em'=>$now]);$v=1;$reason=null;}
            if($v>65535)throw new \InvalidArgumentException('Limite de versões atingido.');
            $id=$this->repo->insert('registro_producao',$data+['lote_producao_id'=>$lot,'versao'=>$v,'situacao'=>'REGISTRADO','registrado_por_id'=>$actor,'registrado_em'=>$now,'registro_anterior_id'=>$previous,'motivo_correcao'=>$reason,'politica_snapshot'=>json_encode(require dirname(__DIR__,2).'/config/consumo.php',JSON_THROW_ON_ERROR)]);
            $this->audit->domainChanged($actor,$id,$old?'PRODUCAO_CORRIGIDA':'PRODUCAO_REGISTRADA','registro_producao',null,['registro_producao_id'=>$id,'versao'=>$v,'data_processamento'=>$data['data_processamento'],'quantidade_aves'=>$data['quantidade_aves'],'base_peso'=>$data['base_peso'],'motivo'=>$reason??'Registro de produção'],$now);return ['id'=>$id];
        })['id'];
    }
    public function detail(int $actor,int $id,string $key): array
    {
        return $this->atomic($actor,$this->readPermission($actor),function(array $p)use($actor,$id,$key):array{$r=$this->repo->production($id);$state=$this->confirmationState($r);$preview=[];foreach($state as $row){$line=['item'=>$row['item'],'quantity'=>null,'warning'=>null];try{if($row['parameter']===null)throw new \InvalidArgumentException('Parâmetro vigente ausente');$line['quantity']=CalculadoraConsumo::calculate($r,$row['parameter'],(int)$row['item']['casas_decimais'])['resultado'];}catch(\InvalidArgumentException $e){$line['warning']=$e->getMessage();}$preview[]=$line;}return ['production'=>$r,'preview'=>$preview,'calculations'=>$this->repo->calculations($id),'events'=>$this->repo->events($id),
            'versions'=>$this->repo->rows('SELECT id,versao,situacao FROM registro_producao WHERE lote_producao_id=? ORDER BY versao',[$r['lote_producao_id']]),'version'=>$this->version($actor,$key,['RF032',$r,$state]),'reanalysisVersion'=>$this->version($actor,$key,['RF020-REANALISE',$r,$state]),'correctionVersion'=>$this->version($actor,$key,['RF032-CORRECAO',$r]),
            'canConfirm'=>AutorizacaoService::allows($p,'confirmar_producao')&&(int)$r['registrado_por_id']!==$actor&&$r['situacao']==='REGISTRADO',
            'canReanalyze'=>AutorizacaoService::allows($p,'confirmar_producao')&&(int)$r['registrado_por_id']!==$actor&&$r['situacao']==='CONFIRMADO'&&$r['pendencias_calculo']!==null&&$r['pendencias_calculo']!=='[]',
            'canAnnul'=>AutorizacaoService::allows($p,'confirmar_producao')&&(int)$r['registrado_por_id']!==$actor&&$r['situacao']==='CONFIRMADO',
            'canRegister'=>AutorizacaoService::allows($p,'registrar_producao')];},'CONSUMO');
    }
    private function readPermission(int $actor): string {$p=(new \Cogran\Repositories\CargoPermissaoRepository($this->pdo))->forUser($actor);foreach(['consultar_consumo','confirmar_producao','registrar_producao'] as $code)if(AutorizacaoService::allows($p,$code,'CONSUMO'))return $code;throw new \DomainException('Consulta de produção negada.');}
    public function index(int $actor): array {return $this->atomic($actor,$this->readPermission($actor),fn():array=>['productions'=>$this->repo->productions(),'items'=>$this->repo->items()],'CONSUMO');}
    public function confirm(int $actor,int $id,array $in,string $key): array
    {
        return $this->atomic($actor,'confirmar_producao',function()use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','confirmar']);if(($in['confirmar']??'')!=='1')throw new \InvalidArgumentException('Confirme explicitamente a operação.');$r=$this->repo->production($id,true);
            if((int)$r['registrado_por_id']===$actor)throw new \DomainException('Quem preparou a produção não pode confirmá-la.');
            if($r['situacao']!=='REGISTRADO')throw new ConflitoEdicaoException('A produção já foi confirmada ou finalizada. Atualize a página; pendências de consumo usam a ação Reanalisar consumo.');
            $this->checkVersion($actor,$key,['RF032',$r,$this->confirmationState($r)],$in);
            return (new CalculoConsumoService($this->pdo,$this->policy))->confirm($actor,$r);
        });
    }
    public function reanalyze(int $actor,int $id,array $in,string $key): array
    {
        return $this->atomic($actor,'confirmar_producao',function()use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','confirmar']);
            if(($in['confirmar']??'')!=='1')throw new \InvalidArgumentException('Solicite explicitamente a reanálise do consumo pendente.');
            $r=$this->repo->production($id,true);
            if((int)$r['registrado_por_id']===$actor)throw new \DomainException('Quem preparou a produção não pode executar a reanálise do consumo.');
            if($r['situacao']!=='CONFIRMADO'||$r['pendencias_calculo']===null||$r['pendencias_calculo']==='[]')throw new ConflitoEdicaoException('A reanálise exige produção confirmada com consumo pendente. Atualize a página.');
            $this->checkVersion($actor,$key,['RF020-REANALISE',$r,$this->confirmationState($r)],$in);
            return (new CalculoConsumoService($this->pdo,$this->policy))->reanalyze($actor,$r);
        });
    }
    public function annul(int $actor,int $id,array $in,string $key): void
    {
        $this->atomic($actor,'confirmar_producao',function()use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','confirmar','motivo']);$r=$this->repo->production($id,true);if((int)$r['registrado_por_id']===$actor)throw new \DomainException('Anulação exige outro usuário autorizado.');$this->checkVersion($actor,$key,['RF032',$r,$this->confirmationState($r)],$in);
            if($r['situacao']!=='CONFIRMADO'||($in['confirmar']??'')!=='1')throw new ConflitoEdicaoException('Confirme a anulação de uma produção confirmada.');$reason=DadosInventario::note($in,'motivo',1000,true);
            if($this->repo->rows("SELECT id FROM registro_producao WHERE registro_anterior_id=? AND situacao='REGISTRADO'",[$id]))throw new ConflitoEdicaoException('Há proposta de correção pendente; decida essa proposta antes de anular.');
            (new CalculoConsumoService($this->pdo,$this->policy))->reverse($actor,$id,$reason);$this->repo->execute("UPDATE registro_producao SET situacao='ANULADO',justificativa_anulacao=? WHERE id=?",[$reason,$id]);
            $this->audit->domainChanged($actor,$id,'PRODUCAO_ANULADA','registro_producao',null,['situacao'=>'ANULADO','motivo'=>$reason],gmdate('Y-m-d H:i:s'));return [];
        });
    }
}
