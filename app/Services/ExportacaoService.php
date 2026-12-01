<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;

final class ExportacaoService extends ServicoM2
{
    private array $limits;
    public function __construct(PDO $pdo,array $policy,?array $limits=null){parent::__construct($pdo,$policy);$this->limits=$limits??require dirname(__DIR__,2).'/config/importacoes.php';}
    public static function sources(): array {return ['ESTOQUE'=>'Estoque / insumos','MOVIMENTACOES'=>'Histórico de movimentações','CONSUMO'=>'Comparação e série de consumo','INVENTARIO'=>'Itens e contagens de um inventário','DIVERGENCIAS'=>'Divergências de inventário','PARAMETROS'=>'Histórico de parâmetros'];}
    public static function filters(string $source): array
    {
        $map=['ESTOQUE'=>['codigo','nome','categoria_id','ativo','ordenar','direcao','nivel'],
            'MOVIMENTACOES'=>['insumo_id','categoria_id','usuario_id','tipo','origem','situacao','data_inicio','data_fim','documento'],
            'CONSUMO'=>['insumo_id','fonte','data_inicio','data_fim','lote_producao_id','peso_min','peso_max','limite_percentual'],
            'INVENTARIO'=>['id'],'DIVERGENCIAS'=>['inventario_id','insumo_id','categoria_id','tolerancia','tratamento','data_inicio','data_fim','ordem'],'PARAMETROS'=>['id']];if(!isset($map[$source]))throw new \InvalidArgumentException('Conjunto de exportação inválido.');return $map[$source];
    }
    public function download(int $actor,string $source,string $format,array $filters,string $key): array
    {
        DadosInsumo::fields($filters,self::filters($source));
        return $this->atomic($actor,'exportar_dados',function(array $rights)use($actor,$source,$format,$filters,$key):array{
            $access=['ESTOQUE'=>'consultar_insumos','MOVIMENTACOES'=>'consultar_historico_movimentacoes','CONSUMO'=>'consultar_consumo','DIVERGENCIAS'=>'consultar_divergencias','PARAMETROS'=>'consultar_consumo'];
            if($source==='INVENTARIO'){$allowed=false;foreach(['realizar_inventario','encerrar_inventario','consultar_divergencias'] as $permission)$allowed=$allowed||AutorizacaoService::allows($rights,$permission);}
            else $allowed=AutorizacaoService::allows($rights,$access[$source],$source==='CONSUMO'?'CONSUMO':($source==='MOVIMENTACOES'?'PROPRIAS':null));
            if($source==='PARAMETROS')$allowed=$allowed&&(AutorizacaoService::allows($rights,'configurar_parametros_consumo')||AutorizacaoService::allows($rights,'consultar_trilha_auditoria','PARAMETROS'));
            if(!$allowed)throw new \DomainException('Sem permissão para consultar o conteúdo solicitado.');
            if($source==='MOVIMENTACOES'&&($rights['consultar_historico_movimentacoes']??null)==='PROPRIAS')$filters['usuario_id']=(string)$actor;
            (new \Cogran\Repositories\ExportacaoRepository($this->pdo))->bound($source,$filters,$this->limits['max_exportacao']);
            $columns=[];$rows=[];$money=AutorizacaoService::allows($rights,'visualizar_valores_monetarios');
            LoteImportacao::read($this->pdo,function()use($actor,$source,$filters,$key,$money,&$columns,&$rows):void{
                if($source==='ESTOQUE'||$source==='MOVIMENTACOES'){
                    $service=$source==='ESTOQUE'?new InsumoConsultaService($this->pdo,$this->policy):new HistoricoMovimentacaoService($this->pdo,$this->policy);
                    $columns=$source==='ESTOQUE'?['codigo','nome','categoria','sigla','saldo','ativo','nivel_estoque']:['id','codigo','nome','tipo','quantidade','sigla','sinal','data_hora_ocorrencia','documento_referencia','origem_registro','situacao','usuario_id','data_hora_registro','motivo','fornecedor','justificativa','saldo_anterior','saldo_posterior','importacao_id','calculo_consumo_id','solicitacao_ajuste_id'];
                    if($money)$columns=array_merge($columns,$source==='ESTOQUE'?['custo_unitario','valor_estoque','valor_estoque_aproximado']:['custo_unitario']);
                    for($page=1;;$page++){$data=$service->search($actor,$filters+['pagina'=>(string)$page]);if($data['total']>$this->limits['max_exportacao'])throw new \InvalidArgumentException('Exportação acima do limite. Restrinja os filtros; nenhum arquivo parcial será gerado.');foreach($data['items'] as $row){if($source==='ESTOQUE')$row['nivel_estoque']=$row['situacao']['nivel'];if($source==='ESTOQUE'&&$money){$value=$row['valor_estoque']??null;$row['valor_estoque']=is_array($value)?$value['value']:null;$row['valor_estoque_aproximado']=$value===null?'Não aplicável':($value['aproximado']?'Sim':'Não');}$rows[]=array_map(static fn($c)=>$row[$c]??'',$columns);}if($page>=$data['pages'])break;}
                }elseif($source==='CONSUMO'){
                    $r=(new ConsumoService($this->pdo,$this->policy))->compare($actor,$filters);$columns=['tipo_registro','codigo_insumo','fonte','estimado','efetivo','desvio_absoluto','desvio_percentual','aviso','calculo_id','parametro_id','producao_id','data_processamento'];
                    $rows=[['RESUMO',$r['item']['codigo'],$r['source'],$r['estimated']??'Não aplicável',$r['effective']??'Não aplicável',$r['delta']??'Não aplicável',$r['percent']??'Não aplicável',$r['warning']??'','','','','']];
                    foreach($r['calculations'] as $c)$rows[]=['CALCULO',$r['item']['codigo'],'ESTIMADO',$c['resultado'],'','','','',$c['id'],$c['parametro_consumo_id'],$c['registro_producao_id'],$c['data_processamento']];
                }elseif($source==='INVENTARIO'){
                    $id=DadosInsumo::integer($filters['id']??null,1,4294967295);$r=(new InventarioService($this->pdo,$this->policy))->detail($actor,$id,$key);
                    if($r['limited']??false)throw new \DomainException('Escopo não permite exportar os itens deste inventário.');
                    $columns=['tipo_registro','id','codigo_corte','nome_corte','categoria_nome_corte','unidade_sigla_corte','casas_decimais_corte','versao','quantidade_fisica','contador_id','data_hora_contagem','observacao'];if(!$r['blind'])$columns[]='saldo_virtual_corte';if($money&&$r['money'])$columns[]='custo_unitario_corte';
                    $byItem=[];foreach($r['items'] as $row){$byItem[$row['id']]=$row;$row['tipo_registro']='ITEM';$rows[]=array_map(static fn($c)=>$row[$c]??'',$columns);}
                    foreach($r['counts'] as $count){$row=$byItem[$count['inventario_item_id']]??[];unset($row['saldo_virtual_corte'],$row['custo_unitario_corte']);$row=array_replace($row,$count,['tipo_registro'=>'CONTAGEM','quantidade_fisica'=>$count['quantidade']]);$rows[]=array_map(static fn($c)=>$row[$c]??'',$columns);}
                }elseif($source==='DIVERGENCIAS'){
                    $s=new InventarioService($this->pdo,$this->policy);$columns=['id','inventario_id','codigo_corte','nome_corte','unidade_sigla_corte','diferenca_quantidade','percentual_divergencia','classificacao_tolerancia','situacao_tratamento','causa_divergencia_id'];if($money)$columns[]='valor_divergencia';
                    for($page=1;;$page++){$r=$s->divergences($actor,$filters+['pagina'=>(string)$page]);if($r['total']>$this->limits['max_exportacao'])throw new \InvalidArgumentException('Exportação acima do limite. Restrinja os filtros.');foreach($r['rows'] as $row)$rows[]=array_map(static fn($c)=>$row[$c]??'',$columns);if($page>=$r['pages'])break;}
                }else{
                    $id=DadosInsumo::integer($filters['id']??null,1,4294967295);$r=(new ParametroConsumoService($this->pdo,$this->policy))->history($actor,$id);$columns=['id','modelo','fator','unidade_fator','base_quantidade_fixa','vigencia_inicio','vigencia_fim','criado_por_id','criado_em','motivo_alteracao','faixas','calculos'];foreach($r['history'] as $row){$row['faixas']=implode(' | ',array_map(static fn($f)=>'['.$f['peso_medio_min'].';'.($f['peso_medio_max']??'sem limite').') fator '.$f['fator'],$row['faixas']));$row['calculos']=implode(' | ',array_map(static fn($c)=>'Cálculo '.$c['id'].' / produção '.$c['registro_producao_id'],$row['calculos']));$rows[]=array_map(static fn($c)=>$row[$c]??'',$columns);}
                }
            });
            if(count($rows)>$this->limits['max_exportacao'])throw new \InvalidArgumentException('Exportação acima do limite. Restrinja os filtros.');
            foreach($rows as &$row)foreach($columns as $n=>$column)if(in_array($column,['data_hora_ocorrencia','data_hora_registro','data_hora_contagem','criado_em'],true)&&($row[$n]??'')!==''){
                $value=(string)$row[$n];$date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
                if($date&&$date->format('Y-m-d H:i:s')===$value)$row[$n]=$date->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d\TH:i:sP');
            }unset($row);
            $size=0;foreach($rows as $row)foreach($row as $v){$size+=strlen((string)$v)+8;if($size>$this->limits['max_bytes'])throw new \InvalidArgumentException('Exportação acima do limite de memória. Restrinja os filtros.');}
            $now=gmdate('Y-m-d H:i:s');$metadata=[['Gerado em UTC',$now],['Conjunto',$source],['Filtros',json_encode($filters,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)],['Observação','Decimais preservados como texto. Células perigosas neutralizadas.']];
            $sheets=['Dados'=>array_merge([$columns],$rows),'Informacoes'=>$metadata];if($format==='CSV')$sheets=['Dados'=>array_merge($metadata,[[]],[$columns],$rows)];
            $bytes=(new PlanilhaService($this->limits))->write($format,$sheets);if(strlen($bytes)>$this->limits['max_bytes'])throw new \InvalidArgumentException('Arquivo exportado acima do limite. Restrinja os filtros.');
            $this->audit->domainChanged($actor,0,'DADOS_EXPORTADOS','exportacao',null,['conjunto'=>$source,'formato'=>$format,'filtros'=>$filters,'linhas'=>count($rows),'campos_monetarios'=>$money],$now);
            return ['bytes'=>$bytes,'formato'=>$format,'linhas'=>count($rows)];
        },$source==='CONSUMO'?'CONSUMO':$source);
    }
}
