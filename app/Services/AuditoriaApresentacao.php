<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Projeção positiva: valores desconhecidos/credenciais/textos livres não são exibidos. */
final class AuditoriaApresentacao
{
    public static function modules(): array
    {
        return ['M1'=>['autenticacao','usuario','cargo','csrf','estado_sessao','rota_privada'],
            'M2'=>['insumo','categoria','unidade_medida','insumo_custo','insumo_parametro_reposicao'],
            'M3'=>['movimentacao','motivo_movimentacao'],'M4'=>['inventario','inventario_item','contagem_fisica','divergencia','solicitacao_ajuste','complemento_ajuste'],
            'M5'=>['lote_producao','registro_producao','parametro_consumo','calculo_consumo','consumo_efetivo'],
            'M6'=>['importacao','exportacao'],'M7'=>['alerta'],'M8'=>['relatorio'],'M9'=>['parametro_global','auditoria']];
    }
    public static function parameterEntities(): array{return ['parametro_global','insumo_custo','insumo_parametro_reposicao','parametro_consumo'];}
    public static function entities(): array{return array_merge(...array_values(self::modules()));}
    public static function reference(?string $raw): string{return $raw!==null&&preg_match('/\A[0-9]{1,19}\z/',$raw)?$raw:'—';}
    public static function action(string $raw): string{return preg_match('/\A[A-Z][A-Z_0-9]{0,59}\z/',$raw)?ucfirst(mb_strtolower(str_replace('_',' ',$raw),'UTF-8')):'Operação registrada';}
    public static function detail(?string $raw,string $entity,bool $money): array
    {
        if($raw===null)return ['values'=>[],'notice'=>'Sem valores registrados ou detalhe acima do limite de leitura.'];
        if(strlen($raw)>32768)return ['values'=>[],'notice'=>'Detalhe acima do limite de leitura.'];
        try{$data=json_decode($raw,true,8,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(\JsonException $e){return ['values'=>[],'notice'=>'Detalhe legado indisponível.'];}
        if(!is_array($data))return ['values'=>[],'notice'=>'Sem detalhamento estruturado.'];
        $allow=['id','chave','valor','vigencia_inicio','vigencia_fim','usuario_id','cargo_id','ativo','versao','situacao','tipo','insumo_id','categoria_id','unidade_medida_id','quantidade','sinal','saldo','saldo_anterior','saldo_posterior','estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias','retroatividade_dias','janela_duplicidade_segundos','inatividade_segundos','senha_minima','historico_senhas','troca_senha_obrigatoria','sessoes_revogadas','motivo_encerramento','politica','validacao_pcp','modelo','base_peso','quantidade_aves','peso_medio','peso_total','fonte','lote_producao_id','registro_producao_id','parametro_consumo_id','calculo_consumo_id','movimentacao_id','movimentacao_referencia_id','inventario_id','contagem_referencia_id','solicitacao_ajuste_id','importacao_id','total_lidas','total_aceitas','total_rejeitadas','responsavel','reconhecido_por_id','pagina','total','formato','linhas','count','tipo_registro','classificacao_tolerancia','tratamento','diferenca_quantidade','diferenca_percentual','limite','tolerancia_percentual','tolerancia_quantidade','data_processamento','data_hora_ocorrencia','data_hora_registro','dia','inicio','fim','data_inicio','data_fim','politica_snapshot','parametros','fontes','filtros','antes','depois','preenchido','origem','causa_id'];
        if($money)$allow=array_merge($allow,['custo_unitario','valor_estoque','valor_diferenca','custo_consumido','custo_total']);
        $globalKey=isset($data['chave'])&&is_string($data['chave'])&&isset(ParametroGlobalCatalogo::all()[$data['chave']])?$data['chave']:null;$nodes=0;
        $clean=function(array $a,int $depth)use(&$clean,&$nodes,$allow,$globalKey):array{
            $out=[];if($depth>4)return $out;
            foreach($a as $k=>$v){if(++$nodes>256)break;if(!is_string($k)||!in_array($k,$allow,true))continue;
                if(is_array($v)){$nested=$clean($v,$depth+1);if($nested)$out[$k]=$nested;continue;}
                if(is_bool($v)||$v===null){$out[$k]=$v;continue;}if(!is_scalar($v))continue;$s=(string)$v;
                if($k==='chave'){if($globalKey!==null&&$s===$globalKey)$out[$k]=$s;continue;}
                if(strlen($s)>80)continue;
                if($k==='valor'&&$globalKey!==null){try{ParametroGlobalCatalogo::value($globalKey,$s);$out[$k]=$v;}catch(\InvalidArgumentException $e){}continue;}
                if(self::safeScalar($k,$s))$out[$k]=$v;
            }return $out;
        };
        return ['values'=>$clean($data,0),'notice'=>'Campos privados, textos livres e campos não reconhecidos são omitidos nesta consulta.'];
    }
    private static function safeScalar(string $key,string $value): bool
    {
        $codes=[
            'modelo'=>['A','B','C','D'],'base_peso'=>['MEDIO','TOTAL','PESO_MEDIO','PESO_TOTAL'],
            'fonte'=>['INFORMADO_DIRETO','APURADO_INVENTARIO','INFORMADO','APURADO'],
            'origem'=>['MANUAL','IMPORTACAO','CALCULO','AJUSTE','WEB','CLI','ROTINA_INTERNA'],
            'formato'=>['TELA','CSV','XLSX','PDF','IMPRESSAO'],'validacao_pcp'=>['PENDENTE'],
            'motivo_encerramento'=>['INATIVIDADE','DURACAO_MAXIMA','SENHA_ALTERADA','CONTA_DESATIVADA','LOGOUT'],
            'classificacao_tolerancia'=>['SEM_DIVERGENCIA','DENTRO','FORA','NAO_CONTADO'],
            'tratamento'=>['EM_TRATAMENTO','TRATADA','PENDENTE'],
            'situacao'=>['ABERTO','EM_CONTAGEM','ENCERRADO','CANCELADO','PENDENTE','GERADO','CONFIRMADO','CONFIRMADA','ESTORNADA','FALHA','SUCESSO','NEGADO','APROVADO','REJEITADO','ATIVO','RECONHECIDO'],
            'tipo'=>['ENTRADA','SAIDA','PERDA','DEVOLUCAO','AJUSTE','CONSUMO','QUINZENAL','EXTRAORDINARIO','MOVIMENTACAO','CONTAGEM','EFETIVO'],
        ];
        if(isset($codes[$key]))return in_array($value,$codes[$key],true);
        if($key==='politica')return (bool)preg_match('/\Am[4-9]-(?:tecnica|provisoria|politicas-provisorias)-v[0-9]{1,3}\z/',$value);
        if(str_starts_with($key,'data_')||str_starts_with($key,'vigencia_')||in_array($key,['dia','inicio','fim'],true))return (bool)preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}(?:[ T][0-9]{2}:[0-9]{2}(?::[0-9]{2}(?:\.[0-9]{1,3})?)?)?\z/',$value);
        // IDs/quantidades não podem transportar um texto opaco disfarçado de código.
        return (bool)preg_match('/\A-?[0-9]{1,19}(?:\.[0-9]{1,6})?\z/',$value);
    }
    public static function date(?string $raw): string{return $raw===null?'Em aberto':(new \DateTimeImmutable($raw,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i:s');}
}
