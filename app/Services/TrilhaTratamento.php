<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Projeção de apresentação: não modifica eventos, não executa comandos no banco. */
final class TrilhaTratamento
{
    private const ACTIONS=[
        'INVENTARIO_ABERTO'=>'Inventário aberto','INVENTARIO_CONTAGEM_INICIADA'=>'Contagem iniciada',
        'CONTAGEM_REGISTRADA'=>'Contagem registrada','RECONTAGEM_REGISTRADA'=>'Recontagem registrada',
        'INVENTARIO_ENCERRADO'=>'Inventário encerrado','INVENTARIO_CANCELADO'=>'Inventário cancelado',
        'DIVERGENCIA_CLASSIFICADA'=>'Causa da divergência classificada','AJUSTE_SOLICITADO'=>'Ajuste solicitado',
        'AJUSTE_COMPLEMENTO_PRODUCAO'=>'Complemento da produção','AJUSTE_APROVADO'=>'Ajuste aprovado',
        'AJUSTE_REJEITADO'=>'Ajuste rejeitado','AJUSTE_REGISTRADO'=>'Movimentação de ajuste registrada',
        'PRODUCAO_REGISTRADA'=>'Produção registrada','PRODUCAO_CONFIRMADA'=>'Produção confirmada',
        'PRODUCAO_CORRIGIDA'=>'Correção de produção proposta','PRODUCAO_ANULADA'=>'Produção anulada',
        'PARAMETRO_CONSUMO_CRIADO'=>'Parâmetro de consumo versionado','CONSUMO_CALCULADO'=>'Consumo calculado',
        'CONSUMO_EFETIVO_REGISTRADO'=>'Consumo efetivo registrado','CONSUMO_PENDENTE'=>'Consumo aguardando análise',
        'CONSUMO_REANALISADO'=>'Consumo reanalisado por solicitação explícita',
        'CONSUMO_REGISTRADO'=>'Consumo registrado','ESTORNO_REGISTRADO'=>'Movimentação estornada',
    ];
    private const LABELS=[
        'tipo'=>'Tipo','escopo_tipo'=>'Abrangência','insumos'=>'Insumos incluídos','responsaveis'=>'Responsáveis',
        'data_hora_corte'=>'Data e hora do corte','politica'=>'Política registrada','versao'=>'Versão',
        'contagem_cega'=>'Contagem cega','tolerancia_modo'=>'Tipo de tolerância','tolerancia_quantidade'=>'Tolerância em quantidade',
        'tolerancia_percentual'=>'Tolerância percentual','exigir_recontagem_fora'=>'Recontagem obrigatória fora da tolerância',
        'situacao'=>'Situação','inventario_id'=>'Inventário','inventario_item_id'=>'Item do inventário',
        'insumo_id'=>'Insumo','quantidade'=>'Quantidade','observacao'=>'Observação','informacao'=>'Informação complementar',
        'nao_contados'=>'Itens sem contagem','itens'=>'Total de itens','ajuste_automatico'=>'Ajuste automático',
        'causa_divergencia_id'=>'Causa provável','classificado_por_id'=>'Classificado por','classificado_em'=>'Classificado em',
        'divergencia_id'=>'Divergência','quantidade_sugerida'=>'Quantidade sugerida','quantidade_solicitada'=>'Quantidade solicitada',
        'quantidade_aprovada'=>'Quantidade aprovada','motivo'=>'Motivo','motivo_decisao'=>'Motivo da decisão',
        'justificativa_quantidade'=>'Justificativa da quantidade','justificativa'=>'Justificativa','origem'=>'Origem da informação',
        'movimentacao_id'=>'Movimentação vinculada','solicitacao_ajuste_id'=>'Solicitação de ajuste',
        'diferenca_quantidade'=>'Diferença','percentual_divergencia'=>'Percentual de divergência','valor_divergencia'=>'Valor da divergência',
        'custo_unitario'=>'Custo unitário','saldo_anterior'=>'Saldo anterior','saldo_posterior'=>'Saldo posterior',
        'registro_producao_id'=>'Registro de produção','parametro_consumo_id'=>'Versão do parâmetro','calculo_consumo_id'=>'Cálculo',
        'identificacao'=>'Identificação do lote','data_processamento'=>'Data de processamento','quantidade_aves'=>'Aves processadas',
        'peso_medio'=>'Peso médio','peso_total'=>'Peso total','base_peso'=>'Base do peso','modelo'=>'Modelo de cálculo',
        'fator'=>'Fator','unidade_fator'=>'Unidade do fator','vigencia_inicio'=>'Início da vigência','vigencia_fim'=>'Fim da vigência',
        'resultado'=>'Consumo estimado','fonte'=>'Fonte','periodo_inicio'=>'Início do período','periodo_fim'=>'Fim do período',
        'inventario_inicial_id'=>'Inventário inicial','inventario_final_id'=>'Inventário final','pendencias'=>'Pendências',
        'motivo_alteracao'=>'Motivo da alteração','unidade'=>'Unidade','precisao'=>'Casas decimais',
    ];
    private const VALUES=['EXTRAORDINARIO'=>'Extraordinário','QUINZENAL'=>'Quinzenal','LISTA'=>'Lista de insumos','TODOS'=>'Todos os insumos','CATEGORIA'=>'Categoria',
        'ABERTO'=>'Aberto','EM_CONTAGEM'=>'Em contagem','ENCERRADO'=>'Encerrado','CANCELADO'=>'Cancelado','PENDENTE'=>'Pendente',
        'APROVADO'=>'Aprovado','REJEITADO'=>'Rejeitado','NENHUMA'=>'Nenhuma','QUANTIDADE'=>'Quantidade','PERCENTUAL'=>'Percentual',
        'RELATO_MANUAL'=>'Relato manual','REGISTRADO'=>'Registrado','CONFIRMADO'=>'Confirmado','SUBSTITUIDO'=>'Substituído','ANULADO'=>'Anulado',
        'MANUAL'=>'Manual','CALCULO'=>'Cálculo','AJUSTE'=>'Ajuste','IMPORTACAO'=>'Importação','GERADO'=>'Gerado','PENDENTE_ANALISE'=>'Pendente de análise',
        'INFORMADO_DIRETO'=>'Informado diretamente','APURADO_INVENTARIO'=>'Apurado por inventário','VIVO'=>'Peso vivo','PROCESSADO'=>'Peso processado'];

    public static function date($v): string
    {
        if(!is_string($v)||!preg_match('/\A\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?)?\z/',$v))return 'Data indisponível';
        try{$d=new \DateTimeImmutable($v,new \DateTimeZone('UTC'));if($d->format('Y-m-d')!==substr($v,0,10))return 'Data indisponível';return strlen($v)===10?$d->format('d/m/Y'):$d->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y \à\s H:i:s');}catch(\Exception $e){return 'Data indisponível';}
    }
    public static function number($v,?int $precision=null,string $unit=''): string
    {
        if(!is_string($v)&&!is_int($v))return 'Valor indisponível';$v=(string)$v;
        if(!preg_match('/\A([+-]?)(\d+)(?:\.(\d+))?\z/',$v,$m))return 'Valor indisponível';
        $f=$m[3]??''; // Nunca arredondar nem truncar metadado histórico na apresentação.
        if($precision!==null&&strlen(rtrim($f,'0'))<=$precision)$f=str_pad(substr($f,0,$precision),$precision,'0');else $f=rtrim($f,'0');
        return $m[1].$m[2].($f===''?'':','.$f).($unit===''?'':' '.$unit);
    }
    public static function present(array $events,array $context=[]): array
    {
        // A consulta de domínio mantém a ordem cronológica; aqui não se descartam/duplicam eventos.
        $out=[];foreach($events as $event){$warnings=[];$groups=[];
            foreach(['valores_anteriores'=>'Antes','valores_posteriores'=>'Informações registradas'] as $column=>$group){
                $raw=$event[$column]??null;if($raw===null||$raw==='')continue;
                try{$payload=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($payload))throw new \UnexpectedValueException();
                    $rows=self::rows($payload,$context,$warnings);if($rows)$groups[]=['label'=>$group,'rows'=>$rows];
                }catch(\Throwable $e){$warnings[]='Detalhes históricos indisponíveis para apresentação. O registro original foi preservado.';}
            }
            $action=(string)($event['acao']??'');if(!isset(self::ACTIONS[$action]))$warnings[]='Este tipo de evento ainda requer um mapeamento de apresentação.';
            $actor=(string)($event['usuario_id']??'');$out[]=['id'=>$event['id']??null,'action'=>$action,'title'=>self::ACTIONS[$action]??'Evento registrado',
                'date'=>self::date($event['data_hora_utc']??null),'actor'=>$context['users'][$actor]??($actor===''?'Sistema / autoria não informada':'Usuário #'.$actor),
                'groups'=>$groups,'warnings'=>array_values(array_unique($warnings))];
        }return $out;
    }
    private static function rows(array $data,array $ctx,array &$warnings): array
    {
        $out=[];foreach($data as $key=>$value){
            if(!isset(self::LABELS[$key])){$warnings[]='Há campos históricos que ainda requerem mapeamento de apresentação.';continue;}
            if(($ctx['limited']??false)&&!in_array($key,['informacao','origem'],true))continue;
            if(!($ctx['money']??false)&&in_array($key,['valor_divergencia','custo_unitario'],true))continue;
            if($key==='politica'&&is_array($value)){$nested=self::rows($value,$ctx,$warnings);foreach($nested as $r)$out[]=$r;continue;}
            $text=self::value((string)$key,$value,$data,$ctx,$warnings);$out[]=['label'=>self::LABELS[$key],'value'=>$text];
        }return $out;
    }
    private static function value(string $key,$value,array $data,array $ctx,array &$warnings): string
    {
        if($value===null)return 'Não informado / não aplicável';
        if(is_bool($value))return $value?'Sim':'Não';
        if(in_array($key,['insumos','responsaveis','nao_contados'],true)&&is_array($value)){
            $parts=[];foreach($value as $v){if(!is_scalar($v)){ $warnings[]='Referência histórica inesperada.';continue; }$id=(string)$v;
                $parts[]=$key==='responsaveis'?($ctx['users'][$id]??'Usuário #'.$id):($key==='nao_contados'?($ctx['inventoryItems'][$id]??'Item #'.$id):($ctx['items'][$id]['label']??'Insumo #'.$id));}
            return $parts?implode('; ',$parts):'Nenhum';
        }
        if(is_array($value)){$warnings[]='Detalhes adicionais estruturados requerem mapeamento.';return 'Detalhes preservados no histórico';}
        if(in_array($key,['data_hora_corte','classificado_em','data_processamento','vigencia_inicio','vigencia_fim','periodo_inicio','periodo_fim'],true))return self::date($value);
        $item=$ctx['items'][(string)($data['insumo_id']??$ctx['itemId']??'')]??$ctx['quantity']??[];
        if(in_array($key,['quantidade','quantidade_sugerida','quantidade_solicitada','quantidade_aprovada','diferenca_quantidade','tolerancia_quantidade','saldo_anterior','saldo_posterior','resultado'],true))return self::number($value,isset($item['precision'])?(int)$item['precision']:null,$item['unit']??'');
        if(in_array($key,['percentual_divergencia','tolerancia_percentual'],true))return self::number($value,null,'%');
        if(in_array($key,['peso_medio','peso_total','fator','custo_unitario','valor_divergencia'],true))return self::number($value);
        if($key==='insumo_id')return $ctx['items'][(string)$value]['label']??'Insumo #'.$value;
        if($key==='classificado_por_id')return $ctx['users'][(string)$value]??'Usuário #'.$value;
        if(str_ends_with($key,'_id'))return (['inventario_id'=>'Inventário','divergencia_id'=>'Divergência','movimentacao_id'=>'Movimentação','solicitacao_ajuste_id'=>'Solicitação de ajuste','inventario_item_id'=>'Item','causa_divergencia_id'=>'Causa','registro_producao_id'=>'Produção','parametro_consumo_id'=>'Parâmetro','calculo_consumo_id'=>'Cálculo','inventario_inicial_id'=>'Inventário','inventario_final_id'=>'Inventário'][$key]??'Registro').' #'.$value;
        if(in_array($key,['tipo','escopo_tipo','situacao','tolerancia_modo','origem','fonte','base_peso'],true)){
            if(isset(self::VALUES[(string)$value]))return self::VALUES[(string)$value];$warnings[]='Há um valor histórico sem tradução cadastrada.';return 'Outro valor registrado: '.(string)$value;
        }
        return is_scalar($value)?(string)$value:'Valor indisponível';
    }
}
