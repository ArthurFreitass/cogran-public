<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\ImportacaoRepository;
use PDO;

/** Prévia sem INSERT operacional. Confirmação chama os serviços oficiais novamente. */
final class ImportacaoLinhaService
{
    private ImportacaoRepository $repo;
    public function __construct(private PDO $pdo,private array $policy){$this->repo=new ImportacaoRepository($pdo);}
    public function prepare(int $actor,string $type,array $rows,string $key): array
    {
        $headers=ModeloImportacao::get($type)['colunas'];if(array_shift($rows)!==$headers)throw new \InvalidArgumentException('Cabeçalhos incompatíveis com o modelo técnico-v1. Baixe o modelo atual.');
        $out=[];$errors=[];$versions=[];$seen=[];$balances=[];$remaining=[];$periods=[];$targets=[];$cache=[];
        $movementPolicy=$type==='MOVIMENTACAO'?ParametroGlobalRuntime::movement($this->pdo,require dirname(__DIR__,2).'/config/movimentacoes.php'):null;
        foreach($rows as $index=>$values){$line=$index+2;$column='estrutura';
            try{
                if(count($values)>count($headers))throw new \InvalidArgumentException('Quantidade de colunas inválida.');$row=array_combine($headers,array_pad($values,count($headers),''));$column='versao_modelo';
                if($row['versao_modelo']!=='tecnico-v1')throw new \InvalidArgumentException('Versão não suportada. Baixe o modelo atual; versões antigas exigem compatibilidade documentada.');
                $column='codigo_insumo';$code=DadosInsumo::text($row,'codigo_insumo',30,true);$found=$this->repo->rows('SELECT i.id,i.ativo,u.ativo unidade_ativa,u.casas_decimais FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE i.codigo=?',[$code]);
                if(count($found)!==1||!(int)$found[0]['ativo']||!(int)$found[0]['unidade_ativa'])throw new \InvalidArgumentException('Insumo inexistente/inativo ou unidade indisponível.');$item=(int)$found[0]['id'];$precision=(int)$found[0]['casas_decimais'];
                // Valida a escala original antes de normalizar; a aritmética interna exige ponto.
                $column='quantidade';$quantity=DadosInsumo::decimal($row['quantidade'],$precision);$input=['confirmar'=>'1','insumo_id'=>(string)$item,'quantidade'=>str_replace(',','.',trim($row['quantidade']))];$operation=['linha'=>$line,'tipo'=>$type,'insumo'=>$item,'input'=>$input,'ordem'=>''];
                if($type==='MOVIMENTACAO'){
                    $column='tipo';$kind=DadosInventario::choice($row['tipo'],['ENTRADA','SAIDA','PERDA','DEVOLUCAO']);$origin=null;$operation['kind']=$kind;
                    if($kind==='DEVOLUCAO'){$column='movimentacao_origem_id';$origin=DadosMovimentacao::id($row['movimentacao_origem_id']);}
                    elseif($row['movimentacao_origem_id']!=='')throw new \InvalidArgumentException('Origem deve ser informada apenas para devolução.');
                    $contextKey=$kind.':'.$item.':'.($origin??'');
                    if(in_array($kind,['ENTRADA','SAIDA'],true)&&$row['justificativa']!=='')throw new \InvalidArgumentException('A coluna justificativa é usada em PERDA/DEVOLUCAO. Para justificativa de duplicidade, utilize o fluxo individual M3.');
                    if($kind==='DEVOLUCAO'&&$row['motivo']!=='')throw new \InvalidArgumentException('Motivo não se aplica à devolução vinculada. Informe a justificativa.');
                    if(!isset($cache[$contextKey])){$cache[$contextKey]=in_array($kind,['ENTRADA','SAIDA'],true)?(new MovimentacaoService($this->pdo,$this->policy))->form($actor,$item,$key,$kind):(new MovimentacaoComplementarService($this->pdo,$this->policy))->form($actor,$kind,$item,$origin,$key);}
                    $form=$cache[$contextKey];$versions[$contextKey]=$form['version'];$state=$form['selected']??$form['state'];
                    if((int)$state['item']['id']!==$item)throw new \InvalidArgumentException('A origem pertence a outro insumo.');
                    $column='data_hora_ocorrencia';$when=DadosMovimentacao::occurrence($row['data_hora_ocorrencia'],gmdate('Y-m-d H:i:s'),$movementPolicy);
                    $operation['ordem']=$when;$input['ocorrencia']=$row['data_hora_ocorrencia'];$column='documento';
                    $input['documento']=in_array($kind,['ENTRADA','SAIDA'],true)?DadosMovimentacao::document($row['documento']):DadosInsumo::text($row,'documento',60);
                    if($kind==='ENTRADA'){
                        if($this->repo->rows("SELECT id FROM movimentacao WHERE insumo_id=? AND documento_referencia=? AND eh_estorno=0 AND situacao='CONFIRMADA' AND tipo_movimentacao_id IN(SELECT id FROM tipo_movimentacao WHERE codigo='ENTRADA')",[$item,$input['documento']]))throw new \InvalidArgumentException('Documento de entrada já registrado.');
                        $input['fornecedor']=DadosInsumo::text($row,'fornecedor',120);$column='custo_unitario';$input['custo_unitario']=$row['custo_unitario']===''?'':DadosInsumo::decimal($row['custo_unitario']);
                        if($input['custo_unitario']!==''&&!$form['money'])throw new \DomainException('Sem permissão para valores monetários.');
                        if($row['motivo']!=='')throw new \InvalidArgumentException('Motivo não se aplica a ENTRADA.');
                    }else{
                        if($row['fornecedor']!==''||$row['custo_unitario']!=='')throw new \InvalidArgumentException('Fornecedor/custo somente para ENTRADA.');
                        $catalog=$form['catalog'];if(!$catalog['type'])throw new \InvalidArgumentException('Tipo de movimentação indisponível.');
                        if(in_array($kind,['SAIDA','PERDA'],true)){$column='motivo';$matches=array_values(array_filter($catalog['reasons'],static fn($r)=>$r['nome']===$row['motivo']));if(count($matches)!==1)throw new \InvalidArgumentException('Informe nome exato de motivo/causa ativo deste tipo.');$input['motivo_movimentacao_id']=(string)$matches[0]['id'];}
                        $column='justificativa';if($kind==='PERDA'||$kind==='DEVOLUCAO')$input['justificativa']=DadosInsumo::text($row,'justificativa',500,true);
                        if($kind==='DEVOLUCAO'){$input['origem_id']=(string)$origin;$available=$remaining[$origin]??$form['source']['remaining'];if(DecimalEstoque::cmp(DecimalEstoque::scaled($quantity),DecimalEstoque::scaled($available))>0)throw new \InvalidArgumentException('Quantidade excede o saldo devolvível.');$remaining[$origin]=DecimalEstoque::format(DecimalEstoque::add(DecimalEstoque::scaled($available),'-'.DecimalEstoque::scaled($quantity)));}
                        // RN028: a importação não fabrica a confirmação individual de duplicidade do M3.
                        $column='duplicidade';$start=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->modify('-'.$movementPolicy['janela_duplicidade_segundos'].' seconds')->format('Y-m-d H:i:s');
                        if($this->repo->rows("SELECT id FROM movimentacao WHERE insumo_id=? AND tipo_movimentacao_id=? AND quantidade=? AND situacao='CONFIRMADA' AND eh_estorno=0 AND data_hora_registro>=?",[$item,$catalog['type']['id'],$quantity,$start]))throw new \InvalidArgumentException('Possível duplicidade: utilize o fluxo individual do M3 para conferir e justificar. Nenhuma baixa automática.');
                    }
                    $balances[$item]=$balances[$item]??$state['saldo'];$operation['sign']=in_array($kind,['ENTRADA','DEVOLUCAO'],true)?1:-1;
                    $signature=[$item,$kind,$quantity,$when,$input['documento'],$origin];
                }elseif($type==='CONTAGEM'){
                    $column='identificacao_inventario';$inventory=DadosInsumo::integer($row['identificacao_inventario'],1,4294967295);$service=new InventarioService($this->pdo,$this->policy);
                    $contextKey='CONTAGEM:'.$inventory;if(!isset($cache[$contextKey]))$cache[$contextKey]=$service->countForm($actor,$inventory,$key);$form=$cache[$contextKey];$versions[$contextKey]=$form['version'];
                    $target=$this->repo->rows('SELECT id,casas_decimais_corte FROM inventario_item WHERE inventario_id=? AND insumo_id=?',[$inventory,$item]);if(count($target)!==1)throw new \InvalidArgumentException('Insumo fora do escopo do inventário.');
                    $targetId=(int)$target[0]['id'];if(isset($targets[$targetId]))throw new \InvalidArgumentException('Mais de uma contagem do mesmo item no arquivo.');$targets[$targetId]=true;
                    $column='quantidade';$quantity=DadosInsumo::decimal($row['quantidade'],(int)$target[0]['casas_decimais_corte']);$column='observacao';$note=DadosInventario::note($row,'observacao',255);
                    $input=['contagens'=>[(string)$targetId=>['quantidade'=>$input['quantidade'],'observacao'=>$note]]];$operation['inventory']=$inventory;$signature=[$inventory,$item];
                }else{
                    $service=new ConsumoService($this->pdo,$this->policy);$contextKey='CONSUMO_EFETIVO';if(!isset($cache[$contextKey]))$cache[$contextKey]=$service->form($actor,$key);$versions[$contextKey]=$cache[$contextKey]['version'];
                    $column='periodo_inicio';$start=DadosConsumo::date($row['periodo_inicio']);$column='periodo_fim';$end=DadosConsumo::date($row['periodo_fim']);if($start>$end||$end>DadosConsumo::today())throw new \InvalidArgumentException('Período inválido ou futuro.');
                    $existing=$this->repo->rows("SELECT periodo_inicio,periodo_fim FROM consumo_efetivo WHERE insumo_id=? AND fonte='INFORMADO_DIRETO'",[$item]);foreach(array_merge($existing,$periods[$item]??[]) as $period)if($period['periodo_inicio']<=$end&&$period['periodo_fim']>=$start)throw new \InvalidArgumentException('Período sobreposto da mesma fonte para este insumo.');$periods[$item][]=['periodo_inicio'=>$start,'periodo_fim'=>$end];
                    $column='identificacao_lote';$lot='';if($row['identificacao_lote']!==''){$lots=$this->repo->rows('SELECT id FROM lote_producao WHERE identificacao=?',[$row['identificacao_lote']]);if(count($lots)!==1)throw new \InvalidArgumentException('Lote inexistente; não será criado automaticamente.');$lot=(string)$lots[0]['id'];}
                    $input+=['fonte'=>'INFORMADO_DIRETO','periodo_inicio'=>$start,'periodo_fim'=>$end,'lote_producao_id'=>$lot];$signature=[$item,$start,$end];
                }
                $column='duplicidade';$fingerprint=hash('sha256',json_encode($signature,JSON_THROW_ON_ERROR));if(isset($seen[$fingerprint]))throw new \InvalidArgumentException('Linha repetida no arquivo.');$seen[$fingerprint]=true;$operation['input']=$input;$out[]=$operation;
            }catch(\InvalidArgumentException|\DomainException|\OutOfBoundsException $e){
                if($e instanceof \DomainException&&LoteImportacao::id($this->pdo)!==null)throw $e;
                $errors[]=['linha'=>$line,'coluna'=>$column,'motivo'=>$e->getMessage()];
            }
        }
        usort($out,static fn($a,$b)=>[$a['ordem'],$a['linha']]<=>[$b['ordem'],$b['linha']]);
        if($type==='MOVIMENTACAO')foreach($out as $op){try{$balances[$op['insumo']]=SaldoEstoqueService::after($balances[$op['insumo']],$op['input']['quantidade'],$op['sign']);}catch(\InvalidArgumentException $e){$errors[]=['linha'=>$op['linha'],'coluna'=>'quantidade','motivo'=>$e->getMessage()];}}
        ksort($versions);return ['operacoes'=>$out,'erros'=>$errors,'versoes'=>$versions,'lidas'=>count($rows),'validas'=>count($rows)-count(array_unique(array_column($errors,'linha')))];
    }
    public function execute(int $actor,array $op,string $key): void
    {
        $input=$op['input'];
        if($op['tipo']==='MOVIMENTACAO'){
            if(in_array($op['kind'],['ENTRADA','SAIDA'],true)){$s=new MovimentacaoService($this->pdo,$this->policy);$input['_versao']=$s->form($actor,$op['insumo'],$key,$op['kind'])['version'];if($op['kind']==='ENTRADA')$s->entry($actor,$input,$key);else $s->exit($actor,$input,$key);}
            else{$s=new MovimentacaoComplementarService($this->pdo,$this->policy);$input['_versao']=$s->form($actor,$op['kind'],$op['insumo'],isset($input['origem_id'])?(int)$input['origem_id']:null,$key)['version'];$s->register($actor,$op['kind'],$input,$key);}
        }elseif($op['tipo']==='CONTAGEM'){$s=new InventarioService($this->pdo,$this->policy);$input['_versao']=$s->countForm($actor,$op['inventory'],$key)['version'];$s->count($actor,$op['inventory'],$input,$key);}
        else{$s=new ConsumoService($this->pdo,$this->policy);$input['_versao']=$s->form($actor,$key)['version'];$s->save($actor,$input,$key);}
    }
}
