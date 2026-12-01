<?php
declare(strict_types=1);
namespace Cogran\Services;

final class CalculadoraConsumo
{
    /** Modelos estruturais da ERS §8.2; nenhum fator industrial predefinido. */
    public static function calculate(array $production,array $parameter,int $precision): array
    {
        if($precision<0||$precision>4)throw new \InvalidArgumentException('Precisão de unidade incompatível.');
        $model=$parameter['modelo'];$factor=$parameter['fator'];$base=(string)$production['quantidade_aves'];
        if($model==='B'){$base=$production['peso_total'];if($base===null)throw new \InvalidArgumentException('Peso total processado não informado.');if($production['base_peso']!=='PROCESSADO')throw new \InvalidArgumentException('Modelo B exige peso total com base processada; não há conversão presumida.');}
        elseif($model==='C'){$factor=null;foreach($parameter['faixas'] as $range){$pm=DecimalConsumo::scaled($production['peso_medio']);if(DecimalEstoque::cmp($pm,DecimalConsumo::scaled($range['peso_medio_min']))>=0&&($range['peso_medio_max']===null||DecimalEstoque::cmp($pm,DecimalConsumo::scaled($range['peso_medio_max']))<0)){$factor=$range['fator'];break;}}if($factor===null)throw new \InvalidArgumentException('Peso médio fora das faixas configuradas.');}
        elseif($model==='D'){if($parameter['base_quantidade_fixa']!=='LOTE')throw new \InvalidArgumentException('Contagem de ocorrências DIA/EVENTO depende de definição adicional; operação bloqueada.');$base='1';}
        elseif($model!=='A')throw new \InvalidArgumentException('Modelo ainda não implementado.');
        if($factor===null)throw new \InvalidArgumentException('Fator não informado.');$rounded=DecimalConsumo::product((string)$base,(string)$factor,$precision);
        if(strlen(ltrim(explode('.',$rounded)[0],'0'))>11)throw new \InvalidArgumentException('Consumo calculado excede DECIMAL(15,4).');
        return ['resultado'=>DecimalConsumo::round(DecimalConsumo::scaled($rounded),6,4),'base'=>(string)$base,'fator'=>(string)$factor,'modelo'=>$model,'precisao'=>$precision,'arredondamento'=>'MEIO_PARA_CIMA'];
    }
}
