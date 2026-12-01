<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Escala6 para fator/peso: reutiliza inteiros em strings do M3; sem float/extensões. */
final class DecimalConsumo
{
    public static function scaled($value,int $places=6): string
    {
        if(!is_string($value)&&!is_int($value))throw new \InvalidArgumentException('Número inválido.');
        if(!preg_match('/\A(-?)(\d+)'.($places?'(?:\.(\d{1,'.$places.'}))?':'').'\z/',(string)$value,$m)||strlen($m[2])>15)throw new \InvalidArgumentException('Número ou precisão inválida.');
        $n=ltrim($m[2].str_pad($m[3]??'',$places,'0'),'0')?:'0';return $m[1]!==''&&$n!=='0'?'-'.$n:$n;
    }
    public static function format(string $n,int $places=6): string
    {
        $negative=str_starts_with($n,'-');$n=str_pad(ltrim($n,'-'),$places+1,'0',STR_PAD_LEFT);
        return ($negative?'-':'').($places===0?$n:substr($n,0,-$places).'.'.substr($n,-$places));
    }
    public static function round(string $n,int $from,int $to): string
    {
        if($to>$from)return self::format($n.str_repeat('0',$to-$from),$to);
        $negative=str_starts_with($n,'-');$digits=str_pad(ltrim($n,'-'),$from-$to+1,'0',STR_PAD_LEFT);$drop=$from-$to;
        $v=$drop?substr($digits,0,-$drop):$digits;if($drop&&(int)$digits[strlen($digits)-$drop]>=5)$v=DecimalEstoque::add($v,'1');
        return self::format(($negative&&trim($v,'0')!==''?'-':'').$v,$to);
    }
    public static function product(string $a,string $b,int $places=4): string {return self::round(DecimalEstoque::mul(self::scaled($a),self::scaled($b)),12,$places);}
    public static function divide(string $a,string $b,int $places=6): ?string
    {
        $x=self::scaled($a);$y=self::scaled($b);if($y==='0')return null;$neg=str_starts_with($x,'-')!==str_starts_with($y,'-');$x=ltrim($x,'-').str_repeat('0',$places);$y=ltrim($y,'-');$rest='0';$q='';
        for($i=0;$i<strlen($x);$i++){$rest=ltrim($rest.$x[$i],'0')?:'0';$d=0;while(DecimalEstoque::cmp($rest,$y)>=0){$rest=DecimalEstoque::add($rest,'-'.$y);$d++;}$q.=$d;}
        if(DecimalEstoque::cmp(DecimalEstoque::mul($rest,'2'),$y)>=0)$q=DecimalEstoque::add($q,'1');$q=ltrim($q,'0')?:'0';return self::format($neg&&$q!=='0'?'-'.$q:$q,$places);
    }
}
