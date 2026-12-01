<?php
declare(strict_types=1);
namespace Cogran\Services;

final class RelatorioCatalogo
{
    public static function all(): array
    {
        return [
            'ESTOQUE'=>['Estoque','Posição dos materiais, parâmetros e valores na data de referência.','stock-search','consultar_insumos'],
            'MOVIMENTACOES'=>['Movimentações','Livro detalhado de entradas, saídas, consumos e compensações.','history','consultar_historico_movimentacoes'],
            'CONSUMO'=>['Produção e consumo','Compare estimado e efetivo, com versões e fontes identificadas.','production','consultar_consumo'],
            'INVENTARIOS'=>['Inventários','Fotografias do corte, contagens versionadas e solicitações de ajuste.','inventory','consultar_divergencias'],
            'DIVERGENCIAS'=>['Divergências','Diferenças registradas, tolerância, causas e tratamento.','loss','consultar_divergencias'],
            'CUSTOS'=>['Custos','Consumo e perdas valorados, com posição financeira do estoque.','report','consultar_insumos'],
            'CRITICO'=>['Estoque crítico','Materiais em reposição, críticos ou em ruptura e sua cobertura.','loss','consultar_insumos'],
            'HISTORICO'=>['Histórico operacional','Registros de movimentações, parâmetros, ajustes e importações.','history','consultar_historico_movimentacoes'],
        ];
    }
    public static function filters(string $type): array
    {
        $all=['ESTOQUE'=>['data_fim','categoria_id','insumo_id','ativo','nivel'],
            'CRITICO'=>['data_fim','categoria_id','insumo_id','nivel'],
            'CUSTOS'=>['data_inicio','data_fim','categoria_id','insumo_id'],
            'MOVIMENTACOES'=>['data_inicio','data_fim','categoria_id','insumo_id','tipo','usuario_id','origem','situacao'],
            'CONSUMO'=>['data_inicio','data_fim','insumo_id','lote_producao_id','fonte'],
            'INVENTARIOS'=>['data_inicio','data_fim','inventario_id','categoria_id','insumo_id','tipo_inventario','situacao','detalhe'],
            'DIVERGENCIAS'=>['data_inicio','data_fim','inventario_id','categoria_id','insumo_id','tolerancia','tratamento'],
            'HISTORICO'=>['data_inicio','data_fim','entidade','usuario_id','insumo_id']];
        if(!isset($all[$type]))throw new \InvalidArgumentException('Selecione um relatório disponível.');
        return $all[$type];
    }
    public static function allowed(array $p,string $type): bool
    {
        if(!isset(self::all()[$type])||!AutorizacaoService::allows($p,'visualizar_relatorios',$type==='CONSUMO'?'CONSUMO':null))return false;
        if($type==='HISTORICO')return AutorizacaoService::allows($p,'consultar_historico_movimentacoes','PROPRIAS')||AutorizacaoService::allows($p,'consultar_divergencias')||AutorizacaoService::allows($p,'consultar_trilha_auditoria','PARAMETROS');
        if($type==='CUSTOS'&&(!AutorizacaoService::allows($p,'visualizar_valores_monetarios')||!AutorizacaoService::allows($p,'consultar_historico_movimentacoes')))return false;
        return AutorizacaoService::allows($p,self::all()[$type][3],$type==='CONSUMO'?'CONSUMO':($type==='MOVIMENTACOES'?'PROPRIAS':null));
    }
    public static function entities(array $p): array
    {
        $out=[];
        if(AutorizacaoService::allows($p,'consultar_historico_movimentacoes','PROPRIAS'))$out['MOVIMENTACOES']='Movimentações';
        if(AutorizacaoService::allows($p,'configurar_parametros_consumo')||AutorizacaoService::allows($p,'consultar_trilha_auditoria','PARAMETROS'))$out['PARAMETROS']='Parâmetros';
        if(AutorizacaoService::allows($p,'consultar_divergencias'))$out['AJUSTES']='Solicitações de ajuste';
        if(AutorizacaoService::allows($p,'importar_arquivos')||AutorizacaoService::allows($p,'consultar_trilha_auditoria','IMPORTACOES'))$out['IMPORTACOES']='Importações';
        return $out;
    }
}
