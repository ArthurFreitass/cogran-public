<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Aritmética inteira decimal em strings, escala 4; sem float/BCMath. */
final class DecimalEstoque
{
    private static function norm(string $n): string {$negative=str_starts_with($n,'-');$n=ltrim($n,'-0');return $n===''?'0':($negative?'-':'').$n;}
    public static function scaled($v): string
    {
        if(!is_string($v)&&!is_int($v))throw new \InvalidArgumentException('Decimal de origem inválido.');
        if(!preg_match('/\A(-?)([0-9]+)(?:\.([0-9]{1,4}))?\z/',(string)$v,$m))throw new \InvalidArgumentException('Decimal de origem inválido.');
        return self::norm($m[1].$m[2].str_pad($m[3]??'',4,'0'));
    }
    public static function cmp(string $a,string $b): int
    {
        $a=self::norm($a);$b=self::norm($b);$an=$a[0]==='-';$bn=$b[0]==='-';if($an!==$bn)return $an?-1:1;
        $x=ltrim($a,'-');$y=ltrim($b,'-');$c=strlen($x)<=>strlen($y);if(!$c)$c=strcmp($x,$y)<=>0;return $an?-$c:$c;
    }
    public static function add(string $a,string $b): string
    {
        $a=self::norm($a);$b=self::norm($b);$an=$a[0]==='-';$bn=$b[0]==='-';$a=ltrim($a,'-');$b=ltrim($b,'-');
        if($an===$bn){$carry=0;$out='';for($i=strlen($a)-1,$j=strlen($b)-1;$i>=0||$j>=0||$carry;$i--,$j--){$n=($i>=0?(int)$a[$i]:0)+($j>=0?(int)$b[$j]:0)+$carry;$out=($n%10).$out;$carry=intdiv($n,10);}return self::norm(($an?'-':'').$out);}
        if(self::cmp($a,$b)<0){[$a,$b]=[$b,$a];$an=$bn;}$borrow=0;$out='';for($i=strlen($a)-1,$j=strlen($b)-1;$i>=0;$i--,$j--){$n=(int)$a[$i]-($j>=0?(int)$b[$j]:0)-$borrow;$borrow=$n<0?1:0;if($n<0)$n+=10;$out=$n.$out;}return self::norm(($an?'-':'').$out);
    }
    public static function mul(string $a,string $b): string
    {
        $negative=($a[0]==='-')!==($b[0]==='-');$a=ltrim($a,'-');$b=ltrim($b,'-');$digits=array_fill(0,strlen($a)+strlen($b),0);
        for($i=strlen($a)-1;$i>=0;$i--)for($j=strlen($b)-1;$j>=0;$j--)$digits[$i+$j+1]+=(int)$a[$i]*(int)$b[$j];
        for($i=count($digits)-1;$i>0;$i--){$digits[$i-1]+=intdiv($digits[$i],10);$digits[$i]%=10;}return self::norm(($negative?'-':'').implode('',$digits));
    }
    public static function ratio(string $n,int $denominator): array
    {
        if($denominator<1)throw new \InvalidArgumentException('Divisor inválido.');$negative=$n[0]==='-';$n=ltrim($n,'-');$remainder=0;$q='';
        for($i=0;$i<strlen($n);$i++){$remainder=$remainder*10+(int)$n[$i];$q.=intdiv($remainder,$denominator);$remainder%=$denominator;}
        return ['value'=>self::format(self::norm(($negative?'-':'').$q)),'aproximado'=>$remainder!==0];
    }
    public static function format(string $n): string
    {
        $n=self::norm($n);$negative=$n[0]==='-';$n=str_pad(ltrim($n,'-'),5,'0',STR_PAD_LEFT);return ($negative?'-':'').substr($n,0,-4).'.'.substr($n,-4);
    }
}
