<?php
declare(strict_types=1);
namespace Cogran\Services;
/** RF045/ERS8.5: frações calculadas por inteiros em strings, sem arredondar CMD intermediário. */
final class ProjecaoEstoque
{
    /** Razão de inteiros com a mesma escala (ex.: produtos monetários de escala8). */
    public static function ratio(string $x,string $y,int $places=4): ?string
    {
        if(!preg_match('/\A-?[0-9]+\z/',$x)||!preg_match('/\A-?[0-9]+\z/',$y))throw new \InvalidArgumentException('Razão inválida.');
        if(DecimalEstoque::cmp($y,'0')===0)return null;$negative=($x[0]==='-')!==($y[0]==='-');$x=ltrim($x,'-').str_repeat('0',$places);$y=ltrim($y,'-');$rest='0';$q='';
        for($i=0;$i<strlen($x);$i++){$rest=ltrim($rest.$x[$i],'0')?:'0';$d=0;while(DecimalEstoque::cmp($rest,$y)>=0){$rest=DecimalEstoque::add($rest,'-'.$y);$d++;}$q.=$d;}
        if(DecimalEstoque::cmp(DecimalEstoque::mul($rest,'2'),$y)>=0)$q=DecimalEstoque::add($q,'1');$q=ltrim($q,'0')?:'0';return DecimalConsumo::format($negative&&$q!=='0'?'-'.$q:$q,$places);
    }
    public static function calculate(string $saldo,?string $net,?int $window,?int $lead,?int $security,string $today): array
    {
        $out=['cobertura'=>null,'dias_pp'=>null,'ruptura'=>null,'pedido'=>null,'vencida'=>false,'motivo'=>'Dados insuficientes para projetar.'];
        if($net===null||$window===null||$window<1||DecimalEstoque::cmp(DecimalEstoque::scaled($net),'0')<0)return $out;
        if(DecimalEstoque::scaled($net)==='0'){$out['motivo']='Sem consumo na janela; cobertura indefinida.';return $out;}
        $numerator=DecimalEstoque::mul(DecimalEstoque::scaled($saldo),(string)$window);
        $days=DecimalConsumo::divide(DecimalEstoque::format($numerator),$net,6);$out['cobertura']=$days;
        $date=static function(string $d)use($today):?string{
            if(DecimalEstoque::cmp(DecimalConsumo::scaled($d),'0')<0)return $today;
            if(DecimalEstoque::cmp(DecimalConsumo::scaled($d),'3650000000')>0)return null;
            // Data civil estimada; parte fracionária exibida em dias e data conservadora sem adiar pedido.
            return (new \DateTimeImmutable($today,new \DateTimeZone('America/Sao_Paulo')))->modify('+'.explode('.',$d)[0].' days')->format('Y-m-d');
        };
        $out['ruptura']=$date($days);$out['motivo']=null;
        if($lead===null||$security===null){$out['motivo']='Prazo ou dias de segurança não configurados.';return $out;}
        $toPP=DecimalEstoque::add($numerator,'-'.DecimalEstoque::mul(DecimalEstoque::scaled($net),(string)($lead+$security)));
        $out['dias_pp']=DecimalConsumo::divide(DecimalEstoque::format($toPP),$net,6);
        $out['vencida']=DecimalEstoque::cmp($toPP,'0')<0;$out['pedido']=$date($out['dias_pp']);if($out['ruptura']===null||$out['pedido']===null)$out['motivo']='Data além do horizonte técnico de dez anos; consulte a cobertura em dias.';return $out;
    }
}
