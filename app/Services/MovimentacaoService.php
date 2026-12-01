<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{MovimentacaoRepository,EntradaInicialRepository,InsumoConsultaRepository};
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class MovimentacaoService extends ServicoM2
{
    private array $movementPolicy;
    private bool $globalPolicy;
    private $clock;
    public function __construct(PDO $pdo,array $policy,?array $movementPolicy=null,?callable $clock=null)
    {
        parent::__construct($pdo,$policy);
        $this->globalPolicy=$movementPolicy===null;
        $this->movementPolicy=DadosMovimentacao::policy($movementPolicy??require dirname(__DIR__,2).'/config/movimentacoes.php');
        $this->clock=$clock??static fn():string=>gmdate('Y-m-d H:i:s');
    }
    private function now(): string {return ($this->clock)();}
    protected function atomic(int $actor,string $permission,callable $operation,?string $scope=null): array
    {
        return parent::atomic($actor,$permission,function(array $p)use($operation):array{
            if($this->globalPolicy)$this->movementPolicy=ParametroGlobalRuntime::movement($this->pdo,require dirname(__DIR__,2).'/config/movimentacoes.php',$this->now());return $operation($p);
        },$scope);
    }
    private function available(array $state): void
    {
        if(!(int)$state['item']['ativo']||!(int)$state['unit']['ativo'])throw new \InvalidArgumentException('Selecione um insumo ativo com unidade ativa.');
    }
    public function form(int $actor,?int $item,string $key,string $kind='ENTRADA'): array
    {
        if(!in_array($kind,['ENTRADA','SAIDA'],true))throw new \InvalidArgumentException('Operação inválida.');
        return $this->atomic($actor,$kind==='SAIDA'?'registrar_saidas':'registrar_entradas',function(array $permissions)use($actor,$item,$key,$kind):array{
            $repo=new MovimentacaoRepository($this->pdo);$out=['items'=>$repo->activeItems(),'selected'=>null,'version'=>null,'money'=>AutorizacaoService::allows($permissions,'visualizar_valores_monetarios'),'movementPolicy'=>$this->movementPolicy];
            $now=new DateTimeImmutable($this->now(),new DateTimeZone('UTC'));$out['localNow']=$now->setTimezone(new DateTimeZone($this->movementPolicy['timezone']))->format('Y-m-d\TH:i');
            if($item!==null){$state=$repo->state($item);$this->available($state);$out['selected']=$state;
                if($kind==='SAIDA'){$catalog=$repo->exitCatalog();$out['catalog']=$catalog;$out['version']=$this->version($actor,$key,['RF017',$state,$catalog]);}
                else $out['version']=$this->version($actor,$key,['RF016',$state]);}
            if($kind==='SAIDA'&&!isset($out['catalog']))$out['catalog']=$repo->exitCatalog();
            return $out;
        });
    }
    public function entry(int $actor,array $input,string $key): int
    {
        try{
            return $this->atomic($actor,'registrar_entradas',function(array $permissions)use($actor,$input,$key):array{
                DadosInsumo::fields($input,['_versao','confirmar','insumo_id','quantidade','ocorrencia','documento','fornecedor','custo_unitario']);
                $id=DadosInsumo::integer($input['insumo_id']??null,1,4294967295);$repo=new MovimentacaoRepository($this->pdo);
                $state=$repo->state($id);$this->available($state);$this->checkVersion($actor,$key,['RF016',$state],$input);
                if(($input['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme o recebimento antes de registrar.');
                $quantity=DadosInsumo::decimal($input['quantidade']??null,(int)$state['unit']['casas_decimais']);
                $after=SaldoEstoqueService::after($state['saldo'],$quantity,1);
                $document=DadosMovimentacao::document($input['documento']??null);
                if($repo->duplicate($id,$document))throw new \InvalidArgumentException('Documento já utilizado em uma entrada confirmada deste insumo.');
                $now=$this->now();$occurred=DadosMovimentacao::occurrence($input['ocorrencia']??null,$now,$this->movementPolicy);
                $supplier=DadosInsumo::text($input,'fornecedor',120);
                $rawCost=DadosInsumo::text($input,'custo_unitario',80);$cost=null;
                if($rawCost!==''){if(!AutorizacaoService::allows($permissions,'visualizar_valores_monetarios'))throw new \DomainException('Acesso monetário negado.');$cost=DadosInsumo::decimal($rawCost);}
                $type=(new EntradaInicialRepository($this->pdo))->type();if($type===null)throw new \InvalidArgumentException('Catálogo ENTRADA indisponível. Nada foi registrado.');
                $d=['insumo_id'=>$id,'tipo_id'=>$type,'quantidade'=>$quantity,'ocorrencia'=>$occurred,'registro'=>$now,'usuario_id'=>$actor,'documento'=>$document,'fornecedor'=>$supplier===''?null:$supplier,'custo'=>$cost,'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after];
                $movement=$this->persist($repo,$d,'ENTRADA_REGISTRADA');
                return ['id'=>$movement];
            })['id'];
        }catch(\PDOException $e){
            if(($e->errorInfo[0]??'')==='45000'&&(int)($e->errorInfo[1]??0)===1644&&strpos((string)($e->errorInfo[2]??''),'Entrada duplicada')!==false)
                throw new \InvalidArgumentException('Documento duplicado. Reabra a entrada e confira o histórico.');
            throw $e;
        }
    }
    private function persist(MovimentacaoRepository $repo,array $d,string $action,array $extra=[]): int
    {
        $id=$repo->insert($d);
        $snapshot=['insumo_id'=>$d['insumo_id'],'tipo_movimentacao_id'=>$d['tipo_id'],'quantidade'=>$d['quantidade'],'sinal'=>$d['sinal']??1,'data_hora_ocorrencia'=>$d['ocorrencia'],'data_hora_registro'=>$d['registro'],'usuario_id'=>$d['usuario_id'],'documento_referencia'=>$d['documento'],'fornecedor'=>$d['fornecedor'],'custo_unitario'=>$d['custo'],'saldo_anterior'=>$d['saldo_anterior'],'saldo_posterior'=>$d['saldo_posterior'],'origem_registro'=>'MANUAL','situacao'=>'CONFIRMADA','eh_estorno'=>0]+$extra;
        if(isset($d['solicitacao_ajuste_id'])){$snapshot['origem_registro']='AJUSTE';$snapshot['solicitacao_ajuste_id']=$d['solicitacao_ajuste_id'];}
        if(isset($d['calculo_consumo_id'])){$snapshot['origem_registro']='CALCULO';$snapshot['calculo_consumo_id']=$d['calculo_consumo_id'];}
        if(LoteImportacao::id($this->pdo)!==null){$snapshot['origem_registro']='IMPORTACAO';$snapshot['importacao_id']=LoteImportacao::id($this->pdo);}
        $snapshot['eh_estorno']=$d['estorno']??0;
        $this->audit->domainChanged($d['usuario_id'],$id,$action,'movimentacao',null,$snapshot,$d['registro']);return $id;
    }
    /** Ponte M5 → livro oficial M3. Chamador já coordena a transação e locks. */
    public function calculatedConsumption(int $actor,int $calculation,string $now): ?int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Consumo exige transação de confirmação.');
        $p=(new \Cogran\Repositories\CargoPermissaoRepository($this->pdo))->forUser($actor);if(!AutorizacaoService::allows($p,'confirmar_producao'))throw new \DomainException('Confirmação não autorizada.');
        $r=new \Cogran\Repositories\ConsumoRepository($this->pdo);$c=$r->rows('SELECT c.*,r.situacao producao_situacao,r.confirmado_por_id,r.registrado_por_id,r.pendencias_calculo FROM calculo_consumo c JOIN registro_producao r ON r.id=c.registro_producao_id WHERE c.id=? FOR UPDATE',[$calculation]);
        if(!$c)throw new \OutOfBoundsException('Cálculo não encontrado.');$c=$c[0];
        if($c['situacao']!=='GERADO'||$c['producao_situacao']!=='CONFIRMADO'||(int)$c['confirmado_por_id']===(int)$c['registrado_por_id']||$c['pendencias_calculo']!=='[]')throw new ConflitoEdicaoException('Cálculo/produção ainda não liberado para baixa integral.');
        $existing=$r->rows('SELECT id FROM movimentacao WHERE calculo_consumo_id=?',[$calculation]);if($existing)return (int)$existing[0]['id'];
        if(DecimalEstoque::scaled($c['resultado'])==='0')return null;
        $repo=new MovimentacaoRepository($this->pdo);$state=$repo->state((int)$c['insumo_id']);$this->available($state);$photo=json_decode($c['fotografia'],true,32,JSON_THROW_ON_ERROR);
        if((int)$photo['unidade_id']!==(int)$state['unit']['id']||(int)$photo['precisao']!==(int)$state['unit']['casas_decimais'])throw new \InvalidArgumentException('Unidade/precisão mudou após o cálculo. Revisão necessária.');
        $quantity=DadosInsumo::storedDecimal($c['resultado'],(int)$state['unit']['casas_decimais']);$after=SaldoEstoqueService::after($state['saldo'],$quantity,-1);
        $types=$r->rows("SELECT id FROM tipo_movimentacao WHERE codigo='CONSUMO' AND ativo=1 AND efeito_saldo='NEGATIVO'");if(!$types)throw new \InvalidArgumentException('Catálogo CONSUMO indisponível.');
        return $this->persist($repo,['insumo_id'=>(int)$c['insumo_id'],'tipo_id'=>$types[0]['id'],'quantidade'=>$quantity,'sinal'=>-1,'ocorrencia'=>$now,'registro'=>$now,'usuario_id'=>$actor,'documento'=>null,'fornecedor'=>null,'custo'=>null,'justificativa'=>'Produção #'.$c['registro_producao_id'].' / cálculo #'.$calculation,'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after,'calculo_consumo_id'=>$calculation],'CONSUMO_REGISTRADO');
    }
    public function reverseCalculatedConsumption(int $actor,int $movement,string $reason,string $now): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Estorno exige transação M5.');$p=(new \Cogran\Repositories\CargoPermissaoRepository($this->pdo))->forUser($actor);if(!AutorizacaoService::allows($p,'confirmar_producao'))throw new \DomainException('Correção não autorizada.');
        $repo=new MovimentacaoRepository($this->pdo);$source=$repo->source($movement,true);if(!$source||!$source['calculo_consumo_id']||$source['eh_estorno'])throw new \InvalidArgumentException('Origem não é consumo calculado.');if($source['situacao']==='ESTORNADA')return;
        if($repo->returns($movement))throw new \InvalidArgumentException('Estorne antes as devoluções vinculadas pelo fluxo autorizado do M3.');$state=$repo->state((int)$source['insumo_id']);$after=SaldoEstoqueService::after($state['saldo'],$source['quantidade'],1);
        $this->persist($repo,['insumo_id'=>(int)$source['insumo_id'],'tipo_id'=>$source['tipo_movimentacao_id'],'quantidade'=>$source['quantidade'],'sinal'=>1,'ocorrencia'=>$now,'registro'=>$now,'usuario_id'=>$actor,'documento'=>null,'fornecedor'=>null,'custo'=>null,'justificativa'=>$reason,'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after,'referencia'=>$movement,'estorno'=>1],'ESTORNO_REGISTRADO');$repo->markReversed($movement);
    }
    /** Ponte M4 → livro M3, dentro da transação da decisão; não aceita quantidade do cliente. */
    public function approvedAdjustment(int $actor,int $request,string $now): int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Ajuste exige transação de aprovação.');
        $permissions=(new \Cogran\Repositories\CargoPermissaoRepository($this->pdo))->forUser($actor);
        if(!AutorizacaoService::allows($permissions,'aprovar_ajuste'))throw new \DomainException('Aprovação não autorizada.');
        $requests=new \Cogran\Repositories\AjusteRepository($this->pdo);$r=$requests->byId($request,true);
        if($r['situacao']!=='APROVADO'||(int)$r['aprovador_id']!==$actor||(int)$r['solicitante_id']===$actor||$requests->movement($request)!==null)throw new ConflitoEdicaoException('Decisão incompatível ou ajuste já registrado.');
        $repo=new MovimentacaoRepository($this->pdo);$state=$repo->state((int)$r['insumo_id']);$this->available($state);
        if($r['casas_decimais_solicitadas']===null||$r['unidade_sigla_solicitada']!==$state['unit']['sigla'])throw new \InvalidArgumentException('Unidade atual incompatível com a solicitação histórica.');
        $sign=str_starts_with((string)$r['quantidade_aprovada'],'-')?-1:1;
        $quantity=DadosInsumo::storedDecimal(ltrim((string)$r['quantidade_aprovada'],'-'),min((int)$state['unit']['casas_decimais'],(int)$r['casas_decimais_solicitadas']));$after=SaldoEstoqueService::after($state['saldo'],$quantity,$sign);
        $d=['insumo_id'=>(int)$r['insumo_id'],'tipo_id'=>$requests->adjustmentType(),'quantidade'=>$quantity,'sinal'=>$sign,'ocorrencia'=>$now,'registro'=>$now,'usuario_id'=>$actor,'documento'=>null,'fornecedor'=>null,'custo'=>null,'justificativa'=>$r['motivo_decisao']??$r['motivo'],'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after,'solicitacao_ajuste_id'=>$request];
        return $this->persist($repo,$d,'AJUSTE_REGISTRADO');
    }
    public function exit(int $actor,array $input,string $key): int
    {
        return $this->atomic($actor,'registrar_saidas',function(array $permissions)use($actor,$input,$key):array{
            DadosInsumo::fields($input,['_versao','confirmar','insumo_id','quantidade','motivo_movimentacao_id','documento','ocorrencia','confirmar_semelhante','justificativa_duplicidade','_duplicidade','_expira_duplicidade']);
            $id=DadosInsumo::integer($input['insumo_id']??null,1,4294967295);$repo=new MovimentacaoRepository($this->pdo);$state=$repo->state($id);$this->available($state);$catalog=$repo->exitCatalog();
            if(!$catalog['type']||!$catalog['reasons'])throw new \InvalidArgumentException('Não há motivos ativos de SAÍDA. Solicite configuração autorizada do catálogo.');
            $this->checkVersion($actor,$key,['RF017',$state,$catalog],$input);
            if(($input['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme a retirada antes de registrar.');
            $quantity=DadosInsumo::decimal($input['quantidade']??null,(int)$state['unit']['casas_decimais']);
            if(DecimalEstoque::cmp(DecimalEstoque::scaled($quantity),DecimalEstoque::scaled($state['saldo']))>0)throw new \InvalidArgumentException('Saldo insuficiente. Disponível: '.$state['saldo'].' '.$state['unit']['sigla'].'. Nenhuma saída foi registrada.');
            $after=SaldoEstoqueService::after($state['saldo'],$quantity,-1);
            $reason=DadosInsumo::integer($input['motivo_movimentacao_id']??null,1,4294967295);
            if(!in_array($reason,array_map('intval',array_column($catalog['reasons'],'id')),true))throw new \InvalidArgumentException('Selecione um motivo ativo pertencente ao tipo SAÍDA.');
            // Referência exigida neste fluxo; não é a chave de bloqueio exclusiva da ENTRADA.
            $document=DadosMovimentacao::document($input['documento']??null);$now=$this->now();
            $occurred=DadosMovimentacao::occurrence($input['ocorrencia']??null,$now,$this->movementPolicy);$instant=new DateTimeImmutable($now,new DateTimeZone('UTC'));
            $start=$instant->modify('-'.$this->movementPolicy['janela_duplicidade_segundos'].' seconds')->format('Y-m-d H:i:s');
            $similar=$repo->similarExits($id,(int)$catalog['type']['id'],$quantity,$start,$now);
            $proposal=[$id,(int)$catalog['type']['id'],$quantity,$reason,$document,$occurred];
            $justification=DuplicidadeMovimentacao::confirm($actor,$key,[$state,$catalog],$proposal,$similar,$this->movementPolicy,$now,$input);
            $d=['insumo_id'=>$id,'tipo_id'=>(int)$catalog['type']['id'],'motivo_id'=>$reason,'sinal'=>-1,'quantidade'=>$quantity,'ocorrencia'=>$occurred,'registro'=>$now,'usuario_id'=>$actor,'documento'=>$document,'fornecedor'=>null,'custo'=>null,'justificativa'=>$justification,'saldo_anterior'=>$state['saldo'],'saldo_posterior'=>$after];
            $movement=$this->persist($repo,$d,'SAIDA_REGISTRADA',['motivo_movimentacao_id'=>$reason,'justificativa'=>$justification,'duplicidade_confirmada'=>(bool)$similar]);
            if($similar)$this->audit->domainChanged($actor,$movement,'DUPLICIDADE_CONFIRMADA','movimentacao',null,['insumo_id'=>$id,'tipo'=>'SAIDA','movimentos_semelhantes'=>$similar,'justificativa'=>$justification,'janela_segundos'=>$this->movementPolicy['janela_duplicidade_segundos']],$now);
            return ['id'=>$movement];
        })['id'];
    }
    public function detail(int $actor,int $id,string $kind='ENTRADA'): array
    {
        if(!in_array($kind,['ENTRADA','SAIDA'],true))throw new \InvalidArgumentException('Operação inválida.');
        return $this->atomic($actor,$kind==='SAIDA'?'registrar_saidas':'registrar_entradas',function(array $permissions)use($actor,$id,$kind):array{
            $money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');
            $row=(new MovimentacaoRepository($this->pdo))->detail($id,$money);if(!$row||$row['tipo']!==$kind)throw new \OutOfBoundsException('Lançamento não encontrado.');
            if((int)$row['usuario_id']!==$actor&&!AutorizacaoService::allows($permissions,'consultar_historico_movimentacoes'))throw new \DomainException('Acesso ao lançamento negado.');
            $r=new InsumoConsultaRepository($this->pdo);$stock=(new InsumoConsultaService($this->pdo,$this->policy))->enrich([$r->detail((int)$row['insumo_id'])],false,$this->now())[(int)$row['insumo_id']];
            return ['movement'=>$row,'money'=>$money,'stock'=>$stock,'movementPolicy'=>$this->movementPolicy];
        });
    }
}
