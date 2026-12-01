<?php
declare(strict_types=1);
namespace Cogran\Services;
/** Apenas apresentação de indicadores; não altera precisão dos registros históricos. */
final class ApresentacaoIndicadores
{
    public static function number($value,int $places=2,string $unit=''): string
    {
        if($value===null)return 'Não disponível';$v=(string)$value;if(!preg_match('/\A(-?)(\d+)(?:\.(\d+))?\z/',$v,$m))return 'Não disponível';
        $fraction=$m[3]??'';$rounded=DecimalConsumo::round($m[1].$m[2].$fraction,strlen($fraction),$places);$parts=explode('.',$rounded);$whole=preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $parts[0]);$text=$whole.($places?','.($parts[1]??''):'');
        return $unit==='BRL'?'R$ '.$text:$text.($unit===''?'':' '.$unit);
    }
}
