<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\MovimentacaoRepository;
use PDO;

/** RF018–RF021: mesmo livro, lock e decimal dos RF016/RF017. */
final class MovimentacaoComplementarService extends ServicoM2
{
    private array $settings;
    private bool $globalPolicy;
    private $clock;
    public function __construct(PDO $pdo,array $policy,?array $settings=null,?callable $clock=null)
    {
        parent::__construct($pdo,$policy);
        $this->globalPolicy=$settings===null;
        $this->settings=DadosMovimentacao::policy($settings??require dirname(__DIR__,2).'/config/movimentacoes.php');
        $this->clock=$clock??static fn():string=>gmdate('Y-m-d H:i:s');
    }
    protected function atomic(int $actor,string $permission,callable $operation,?string $scope=null): array
    {
        return parent::atomic($actor,$permission,function(array $p)use($operation):array{
            if($this->globalPolicy)$this->settings=ParametroGlobalRuntime::movement($this->pdo,require dirname(__DIR__,2).'/config/movimentacoes.php',($this->clock)());return $operation($p);
        },$scope);
    }
    public static function permission(string $kind): string
    {
        $map=['PERDA'=>'registrar_perdas','DEVOLUCAO'=>'registrar_devolucoes','CONSUMO'=>'configurar_parametros_consumo','ESTORNO'=>'estornar_movimentacao'];
        if(!isset($map[$kind]))throw new \InvalidArgumentException('Operação inválida.');
        return $map[$kind];
    }
    private function context(int $actor,string $kind,?int $item,?int $origin,array $rights): array
    {
        $repo=new MovimentacaoRepository($this->pdo);$source=null;$state=null;$catalog=null;
        if(in_array($kind,['DEVOLUCAO','ESTORNO'],true)){
            if($origin!==null){$hint=$repo->source($origin);if(!$hint)throw new \OutOfBoundsException('Movimentação de origem não encontrada.');$item=(int)$hint['insumo_id'];}
            else $item=null;
        }
        if($item!==null){
            $state=$repo->state($item);
            if($kind!=='ESTORNO'&&(!(int)$state['item']['ativo']||!(int)$state['unit']['ativo']))throw new \InvalidArgumentException('Insumo e unidade devem estar ativos.');
        }
        if($origin!==null&&$state){
            $source=$repo->source($origin,true);
            if(!$source||$source['situacao']!=='CONFIRMADA'||(int)$source['eh_estorno'])throw new \InvalidArgumentException('Origem deve estar confirmada e não estornada.');
            if((int)$source['usuario_id']!==$actor&&!AutorizacaoService::allows($rights,'consultar_historico_movimentacoes'))throw new \DomainException('Consulta de origem alheia negada.');
            if($kind==='DEVOLUCAO'&&(!in_array($source['tipo'],['SAIDA','CONSUMO'],true)||(int)$source['sinal']!==-1))throw new \InvalidArgumentException('Devolução exige origem SAÍDA ou CONSUMO.');
            if($kind==='ESTORNO'&&$source['tipo']==='AJUSTE')throw new \InvalidArgumentException('AJUSTE exige nova solicitação; não permite estorno direto.');
            if($kind==='ESTORNO'&&($source['calculo_consumo_id']??null)!==null)throw new \InvalidArgumentException('Consumo calculado exige correção ou anulação da produção no M5.');
            $source['returns']=$repo->returns($origin);
            if($kind==='ESTORNO'&&$source['returns'])throw new \InvalidArgumentException('Estorne antes as devoluções vinculadas ainda confirmadas.');
            $source['remaining']=DecimalEstoque::format(DecimalEstoque::add(DecimalEstoque::scaled((string)$source['quantidade']),'-'.$repo->returnedScaled($source['returns'])));
        }
        if($kind!=='ESTORNO')$catalog=$repo->catalog($kind);
        return ['state'=>$state,'source'=>$source,'catalog'=>$catalog];
    }
    public function form(int $actor,string $kind,?int $item,?int $origin,string $key): array
    {
        return $this->atomic($actor,self::permission($kind),function(array $rights)use($actor,$kind,$item,$origin,$key):array{
            $this->consumeAccess($kind,$rights);
            $context=$this->context($actor,$kind,$item,$origin,$rights);
            return $context+['kind'=>$kind,'items'=>(new MovimentacaoRepository($this->pdo))->activeItems(),
                'version'=>$context['state']?$this->version($actor,$key,[$kind,$context]):null,
                'localNow'=>(new \DateTimeImmutable(($this->clock)(),new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($this->settings['timezone']))->format('Y-m-d\TH:i')];
        });
    }
    private function consumeAccess(string $kind,array $rights): void
    {
        // Porta conservadora D09: dois direitos existentes de gestão de consumo, sem cargo por nome.
        if($kind==='CONSUMO'&&!AutorizacaoService::allows($rights,'consultar_consumo'))throw new \DomainException('Acesso ao consumo manual negado.');
    }
    public function register(int $actor,string $kind,array $input,string $key): int
    {
        return $this->atomic($actor,self::permission($kind),function(array $rights)use($actor,$kind,$input,$key):array{
            $this->consumeAccess($kind,$rights);
            DadosInsumo::fields($input,['_versao','confirmar','insumo_id','origem_id','quantidade','ocorrencia','documento','motivo_movimentacao_id','justificativa','confirmar_semelhante','justificativa_duplicidade','_duplicidade','_expira_duplicidade']);
            $origin=in_array($kind,['DEVOLUCAO','ESTORNO'],true)?DadosMovimentacao::id($input['origem_id']??null):null;
            $item=$origin===null?DadosInsumo::integer($input['insumo_id']??null,1,4294967295):null;
            $context=$this->context($actor,$kind,$item,$origin,$rights);$state=$context['state'];$source=$context['source'];$catalog=$context['catalog'];
            if($kind==='PERDA'&&(!$catalog['type']||!$catalog['reasons']))throw new \InvalidArgumentException('Não há causas ativas de PERDA. Solicite configuração autorizada.');
            $this->checkVersion($actor,$key,[$kind,$context],$input);
            if(($input['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme os dados da movimentação.');
            if($kind==='ESTORNO'&&($input['quantidade']??'')!=='')throw new \InvalidArgumentException('O estorno é integral; não envie quantidade parcial.');
            $now=($this->clock)();$when=DadosMovimentacao::occurrence($input['ocorrencia']??null,$now,$this->settings);
            $quantity=$kind==='ESTORNO'?DadosInsumo::storedDecimal((string)$source['quantidade'],(int)$state['unit']['casas_decimais']):DadosInsumo::decimal($input['quantidade']??null,(int)$state['unit']['casas_decimais']);
            $justification=DadosInsumo::text($input,'justificativa',500,true);
            $reason=null;$document=null;
            if($kind==='PERDA'){
                if(!$catalog['type']||!$catalog['reasons'])throw new \InvalidArgumentException('Não há causas ativas de PERDA. Solicite configuração autorizada.');
                $reason=DadosInsumo::integer($input['motivo_movimentacao_id']??null,1,4294967295);
                if(!in_array($reason,array_map('intval',array_column($catalog['reasons'],'id')),true))throw new \InvalidArgumentException('Selecione causa ativa de PERDA.');
            }
            if($kind!=='ESTORNO'&&!$catalog['type'])throw new \InvalidArgumentException('Tipo de movimentação indisponível.');
            if(($input['documento']??'')!=='')$document=DadosMovimentacao::document($input['documento']);
            $sign=$kind==='DEVOLUCAO'?1:($kind==='ESTORNO'?-(int)$source['sinal']:-1);
            if($kind==='DEVOLUCAO'&&DecimalEstoque::cmp(DecimalEstoque::scaled($quantity),DecimalEstoque::scaled($source['remaining']))>0)throw new \InvalidArgumentException('Quantidade excede o saldo devolvível: '.$source['remaining'].'.');
            $after=SaldoEstoqueService::after($state['saldo'],$quantity,$sign);
            $repo=new MovimentacaoRepository($this->pdo);$similar=[];$duplicateJustification=null;
            if($kind!=='ESTORNO'){
                $start=(new \DateTimeImmutable($now,new \DateTimeZone('UTC')))->modify('-'.$this->settings['janela_duplicidade_segundos'].' seconds')->format('Y-m-d H:i:s');
                $similar=$repo->similarExits((int)$state['item']['id'],(int)$catalog['type']['id'],$quantity,$start,$now);
                $duplicateJustification=DuplicidadeMovimentacao::confirm($actor,$key,$context,[$kind,$quantity,$reason,$document,$when,$origin,$justification],$similar,$this->settings,$now,$input);
            }
            $d=['insumo_id'=>(int)$state['item']['id'],'tipo_id'=>$kind==='ESTORNO'?(int)$source['tipo_movimentacao_id']:(int)$catalog['type']['id'],'motivo_id'=>$kind==='ESTORNO'?$source['motivo_movimentacao_id']:$reason,'quantidade'=>$quantity,'sinal'=>$sign,'ocorrencia'=>$when,'registro'=>$now,'usuario_id'=>$actor,'documento'=>$document,'fornecedor'=>null,'custo'=>null,'justificativa'=>$justification,'referencia'=>$origin,'estorno'=>$kind==='ESTORNO'?1:0,'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after];
            $id=$repo->insert($d);
            if($kind==='ESTORNO')$repo->markReversed($origin);
            $snapshot=['insumo_id'=>$d['insumo_id'],'tipo_movimentacao_id'=>$d['tipo_id'],'motivo_movimentacao_id'=>$d['motivo_id'],'quantidade'=>$quantity,'sinal'=>$sign,'data_hora_ocorrencia'=>$when,'data_hora_registro'=>$now,'usuario_id'=>$actor,'documento_referencia'=>$document,'justificativa'=>$justification,'fornecedor'=>null,'custo_unitario'=>null,'origem_registro'=>'MANUAL','situacao'=>'CONFIRMADA','eh_estorno'=>$d['estorno'],'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after,'movimentacao_referencia_id'=>$origin,'duplicidade_confirmada'=>(bool)$similar];
            if(LoteImportacao::id($this->pdo)!==null){$snapshot['origem_registro']='IMPORTACAO';$snapshot['importacao_id']=LoteImportacao::id($this->pdo);}
            $this->audit->domainChanged($actor,$id,$kind.'_REGISTRAD'.($kind==='PERDA'||$kind==='DEVOLUCAO'?'A':'O'),'movimentacao',null,$snapshot,$now);
            if($kind==='ESTORNO')$this->audit->domainChanged($actor,$origin,'MOVIMENTACAO_ESTORNADA','movimentacao',['situacao'=>'CONFIRMADA'],['situacao'=>'ESTORNADA','estorno_id'=>$id,'justificativa'=>$justification],$now);
            if($similar)$this->audit->domainChanged($actor,$id,'DUPLICIDADE_CONFIRMADA','movimentacao',null,['tipo'=>$kind,'movimentos_semelhantes'=>$similar,'justificativa'=>$duplicateJustification,'janela_segundos'=>$this->settings['janela_duplicidade_segundos']],$now);
            return ['id'=>$id];
        })['id'];
    }
}
