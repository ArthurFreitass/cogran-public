<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;
use Cogran\Repositories\{AjusteRepository,InventarioRepository,MovimentacaoRepository,CargoPermissaoRepository};

final class AjusteService extends ServicoM2
{
    private AjusteRepository $repo;
    private InventarioRepository $inventories;
    public function __construct(PDO $pdo,array $policy)
    {
        parent::__construct($pdo,$policy);$this->inventories=new InventarioRepository($pdo);$this->inventories->assertSchema();$this->repo=new AjusteRepository($pdo);
    }
    protected function atomic(int $actor,string $permission,callable $operation,?string $scope=null): array
    {
        try{return parent::atomic($actor,$permission,$operation,$scope);}
        catch(\InvalidArgumentException|ConflitoEdicaoException $e){
            if(in_array($permission,['solicitar_ajuste','aprovar_ajuste'],true))$this->audit->event($actor,$permission==='solicitar_ajuste'?'AJUSTE_SOLICITACAO_RECUSADA':'AJUSTE_DECISAO_RECUSADA','NEGADO',gmdate('Y-m-d H:i:s'),'solicitacao_ajuste');throw $e;
        }
    }
    private function permission(int $actor): string
    {
        $p=(new CargoPermissaoRepository($this->pdo))->forUser($actor);foreach(['aprovar_ajuste','solicitar_ajuste','consultar_divergencias'] as $c)if(AutorizacaoService::allows($p,$c))return $c;
        if(AutorizacaoService::allows($p,'consultar_divergencias','CONSUMO')&&AutorizacaoService::allows($p,'registrar_producao'))return 'consultar_divergencias';throw new \DomainException('Consulta de ajustes não autorizada.');
    }
    private function target(?int $divergence,?int $item): array
    {
        if($divergence!==null){
            $d=$this->inventories->divergence($divergence,false,true);if($item!==null&&$item!==(int)$d['insumo_id'])throw new \InvalidArgumentException('Insumo incompatível com a divergência.');
            return ['divergence'=>$d,'item'=>['id'=>(int)$d['insumo_id'],'codigo'=>$d['codigo_corte'],'nome'=>$d['nome_corte'],'sigla'=>$d['unidade_sigla_corte'],'casas_decimais'=>$d['casas_decimais_corte']],'suggested'=>$d['diferenca_quantidade']];
        }
        if($item===null)throw new \InvalidArgumentException('Selecione o insumo para a solicitação avulsa.');
        $s=(new MovimentacaoRepository($this->pdo))->state($item);if(!(int)$s['item']['ativo']||!(int)$s['unit']['ativo'])throw new \InvalidArgumentException('Insumo ou unidade indisponível.');
        return ['divergence'=>null,'item'=>['id'=>$item,'codigo'=>$s['item']['codigo'],'nome'=>$s['item']['nome'],'sigla'=>$s['unit']['sigla'],'casas_decimais'=>$s['unit']['casas_decimais']],'suggested'=>null];
    }
    public function newForm(int $actor,?int $divergence,?int $item,string $key): array
    {
        return $this->atomic($actor,'solicitar_ajuste',function()use($actor,$divergence,$item,$key):array{
            $target=$item===null&&$divergence===null?null:$this->target($divergence,$item);$operation=bin2hex(random_bytes(24));
            // Só dados necessários ao pedido; a folha de contagem não utiliza esta projeção.
            return ['target'=>$target===null?null:['item'=>$target['item'],'suggested'=>$target['suggested'],'divergence_id'=>$divergence],'items'=>(new MovimentacaoRepository($this->pdo))->activeItems(),'causes'=>$this->inventories->causes(),'operation'=>$operation,'version'=>$this->version($actor,$key,['RF028',$operation,$divergence,$target['item']['id']??null])];
        });
    }
    public function request(int $actor,array $in,string $key): int
    {
        return $this->atomic($actor,'solicitar_ajuste',function()use($actor,$in,$key):array{
            DadosInsumo::fields($in,['_versao','_operacao','divergencia_id','insumo_id','quantidade','causa_divergencia_id','motivo','justificativa_quantidade','confirmar']);
            $op=DadosInsumo::text($in,'_operacao',48,true);if(!preg_match('/\A[a-f0-9]{48}\z/',$op))throw new \InvalidArgumentException('Confirmação inválida.');
            $divergence=($in['divergencia_id']??'')===''?null:DadosInsumo::integer($in['divergencia_id'],1,4294967295);$item=DadosInsumo::integer($in['insumo_id']??null,1,4294967295);
            $this->checkVersion($actor,$key,['RF028',$op,$divergence,$item],$in);if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme a solicitação.');
            $target=$this->target($divergence,$item);if($target['item']['casas_decimais']===null)throw new EstruturaInventarioPendenteException('Solicitação sem precisão histórica disponível.');
            $qty=DadosInventario::signed($in['quantidade']??null,(int)$target['item']['casas_decimais']);$cause=DadosInsumo::integer($in['causa_divergencia_id']??null,1,4294967295);$reason=DadosInventario::note($in,'motivo',1000,true);$justification=DadosInventario::note($in,'justificativa_quantidade',1000,$divergence===null||DecimalEstoque::cmp(DecimalEstoque::scaled($qty),DecimalEstoque::scaled((string)$target['suggested']))!==0);
            $hash=hash_hmac('sha256','RF028:'.$actor.':'.$op,$key);$signature=hash('sha256',json_encode([$divergence,$item,$qty,$cause,$reason,$justification],JSON_THROW_ON_ERROR));$existing=$this->repo->opening($hash);
            if($existing){if(!hash_equals($existing['assinatura_solicitacao'],$signature))throw new ConflitoEdicaoException('Confirmação já utilizada com outros dados.');return ['id'=>(int)$existing['id']];}
            if(!in_array($cause,array_map('intval',array_column($this->inventories->causes(),'id')),true))throw new \InvalidArgumentException('Selecione uma causa ativa.');
            $d=$target['divergence'];if($d!==null){
                if($d['inventario_situacao']!=='ENCERRADO'||$d['classificacao_tolerancia']!=='FORA'||$d['situacao_tratamento']==='TRATADA'||$this->repo->pending($divergence))throw new ConflitoEdicaoException('Divergência indisponível ou com solicitação pendente.');
                if(!is_string($d['politica_snapshot']))throw new EstruturaInventarioPendenteException('Divergência legada sem política histórica.');
                $ip=DadosInventario::policy(json_decode($d['politica_snapshot'],true,512,JSON_THROW_ON_ERROR));if($ip['exigir_recontagem_fora']&&(int)$d['versao_contagem']<2)throw new \InvalidArgumentException('Realize a recontagem exigida antes de solicitar ajuste.');
            }
            $now=gmdate('Y-m-d H:i:s');$it=$target['item'];$data=['divergencia_id'=>$divergence,'insumo_id'=>$item,'quantidade_sugerida'=>$target['suggested'],'quantidade_solicitada'=>$qty,'motivo'=>$reason,'causa_divergencia_id'=>$cause,'situacao'=>'PENDENTE','solicitante_id'=>$actor,'data_hora_solicitacao'=>$now,'chave_solicitacao'=>$hash,'assinatura_solicitacao'=>$signature,'justificativa_quantidade'=>$justification===''?null:$justification,'codigo_insumo_solicitado'=>$it['codigo'],'nome_insumo_solicitado'=>$it['nome'],'unidade_sigla_solicitada'=>$it['sigla'],'casas_decimais_solicitadas'=>$it['casas_decimais']];$id=$this->repo->create($data);
            if($divergence!==null)$this->inventories->treatment($divergence,'EM_TRATAMENTO');
            $this->audit->domainChanged($actor,$id,'AJUSTE_SOLICITADO','solicitacao_ajuste',null,['divergencia_id'=>$divergence,'insumo_id'=>$item,'quantidade_sugerida'=>$target['suggested'],'quantidade_solicitada'=>$qty,'motivo'=>$reason,'causa_divergencia_id'=>$cause,'justificativa_quantidade'=>$justification,'situacao'=>'PENDENTE'],$now);return ['id'=>$id];
        })['id'];
    }
    public function search(int $actor,array $in): array
    {
        return $this->atomic($actor,$this->permission($actor),function(array $p)use($actor,$in):array{
            DadosInsumo::fields($in,['situacao','pagina']);$state=($in['situacao']??'')===''?null:DadosInventario::choice($in['situacao'],['PENDENTE','APROVADO','REJEITADO']);$page=($in['pagina']??'')===''?1:DadosInsumo::integer($in['pagina'],1,1000000);
            $canApprove=AutorizacaoService::allows($p,'aprovar_ajuste');$limited=!$canApprove&&!AutorizacaoService::allows($p,'solicitar_ajuste')&&!AutorizacaoService::allows($p,'consultar_divergencias');
            if($limited)return $this->repo->productionSearch($state,$page)+['input'=>$in,'limited'=>true,'canApprove'=>false,'canRequest'=>false];
            $onlyOwn=!$canApprove&&!AutorizacaoService::allows($p,'consultar_divergencias');return $this->repo->search($onlyOwn?$actor:null,$state,$page)+['input'=>$in,'canApprove'=>$canApprove,'canRequest'=>AutorizacaoService::allows($p,'solicitar_ajuste')];
        },'CONSUMO');
    }
    private function stock(array $r): ?array {return $r['situacao']==='PENDENTE'?(new MovimentacaoRepository($this->pdo))->state((int)$r['insumo_id']):null;}
    public function detail(int $actor,int $id,string $key): array
    {
        return $this->atomic($actor,$this->permission($actor),function(array $p)use($actor,$id,$key):array{
            $approve=AutorizacaoService::allows($p,'aprovar_ajuste');$limited=!$approve&&!AutorizacaoService::allows($p,'solicitar_ajuste')&&!AutorizacaoService::allows($p,'consultar_divergencias');
            if($limited){$r=$this->repo->productionRequest($id);return ['request'=>$r,'limited'=>true,'canDecide'=>false,'selfApproval'=>false,'events'=>$this->inventories->adjustmentEvents($id,true),'movementId'=>null,'stock'=>null,'version'=>$this->version($actor,$key,['RF028-A3',$r])];}
            $r=$this->repo->byId($id,true);if(!$approve&&!AutorizacaoService::allows($p,'consultar_divergencias')&&(int)$r['solicitante_id']!==$actor)throw new \DomainException('Solicitação fora do seu escopo.');
            $stock=$approve?$this->stock($r):null;return ['request'=>$r,'stock'=>$stock,'canDecide'=>$approve&&(int)$r['solicitante_id']!==$actor&&$r['situacao']==='PENDENTE','selfApproval'=>$approve&&(int)$r['solicitante_id']===$actor,'events'=>$this->inventories->adjustmentEvents($id),'movementId'=>$this->repo->movement($id),'version'=>$this->version($actor,$key,['RF029',$r,$stock])];
        },'CONSUMO');
    }
    public function complement(int $actor,int $id,array $in,string $key): void
    {
        $this->atomic($actor,'registrar_producao',function(array $p)use($actor,$id,$in,$key):array{
            if(!AutorizacaoService::allows($p,'consultar_divergencias','CONSUMO'))throw new \DomainException('Complementação não autorizada.');
            DadosInsumo::fields($in,['_versao','informacao']);$r=$this->repo->productionRequest($id,true);$this->checkVersion($actor,$key,['RF028-A3',$r],$in);
            if($r['situacao']!=='PENDENTE')throw new ConflitoEdicaoException('Solicitação já decidida.');$note=DadosInventario::note($in,'informacao',1000,true);
            $this->audit->domainChanged($actor,$id,'AJUSTE_COMPLEMENTO_PRODUCAO','complemento_ajuste',null,['informacao'=>$note,'origem'=>'RELATO_MANUAL'],$this->nowForComplement());return [];
        });
    }
    private function nowForComplement(): string {return gmdate('Y-m-d H:i:s');}
    public function decide(int $actor,int $id,array $in,string $key): ?int
    {
        $out=$this->atomic($actor,'aprovar_ajuste',function()use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','decisao','quantidade','motivo_decisao','confirmar']);$r=$this->repo->byId($id,true);
            if($r['situacao']!=='PENDENTE')throw new ConflitoEdicaoException('A solicitação já foi decidida.');if((int)$r['solicitante_id']===$actor)throw new \DomainException('Solicitante não pode aprovar nem rejeitar o próprio ajuste.');
            $stock=$this->stock($r);$this->checkVersion($actor,$key,['RF029',$r,$stock],$in);if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme a decisão.');
            $decision=DadosInventario::choice($in['decisao']??null,['APROVADO','REJEITADO']);$quantity=null;
            if($decision==='APROVADO'){
                if($r['casas_decimais_solicitadas']===null)throw new EstruturaInventarioPendenteException('Solicitação legada sem precisão histórica.');
                $quantity=DadosInventario::signed($in['quantidade']??null,(int)$r['casas_decimais_solicitadas']);
            }
            $different=$quantity!==null&&DecimalEstoque::cmp(DecimalEstoque::scaled($quantity),DecimalEstoque::scaled((string)$r['quantidade_solicitada']))!==0;
            $reason=DadosInventario::note($in,'motivo_decisao',1000,$decision==='REJEITADO'||$different);$now=gmdate('Y-m-d H:i:s');
            $this->repo->decide($id,$decision,$actor,$now,$quantity,$reason);$movement=null;
            if($decision==='APROVADO')$movement=(new MovimentacaoService($this->pdo,$this->policy))->approvedAdjustment($actor,$id,$now);
            if($r['divergencia_id']!==null)$this->inventories->treatment((int)$r['divergencia_id'],'TRATADA');
            $this->audit->domainChanged($actor,$id,$decision==='APROVADO'?'AJUSTE_APROVADO':'AJUSTE_REJEITADO','solicitacao_ajuste',['situacao'=>'PENDENTE'],['situacao'=>$decision,'quantidade_aprovada'=>$quantity,'motivo_decisao'=>$reason,'movimentacao_id'=>$movement,'divergencia_id'=>$r['divergencia_id']],$now);return ['movement'=>$movement];
        });return $out['movement'];
    }
}
