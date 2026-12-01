<?php
declare(strict_types=1);
namespace Cogran\Services;

/** ERS v0.2 §8.8; apresentação em 4 casas percentuais / 2 monetárias, half-up. */
final class ApuracaoInventario
{
    private static function rounded(string $n,int $divisor,int $scale): array
    {
        $negative=str_starts_with($n,'-');$n=ltrim($n,'-');$rem=0;$q='';
        for($i=0;$i<strlen($n);$i++){$rem=$rem*10+(int)$n[$i];$q.=intdiv($rem,$divisor);$rem%=$divisor;}
        $q=ltrim($q,'0');$q=$q===''?'0':$q;if($rem*2>=$divisor)$q=DecimalEstoque::add($q,'1');
        $q=str_pad($q,$scale+1,'0',STR_PAD_LEFT);$v=substr($q,0,-$scale).'.'.substr($q,-$scale);
        return ['value'=>($negative&&trim($q,'0')!==''?'-':'').$v,'aproximado'=>$rem!==0];
    }
    public static function calculate(array $item,?array $count,array $policy): array
    {
        $out=['classificacao_tolerancia'=>'NAO_CONTADO','diferenca_quantidade'=>null,'percentual_divergencia'=>null,'valor_divergencia'=>null,'contagem_referencia_id'=>null,'percentual_aproximado'=>0,'valor_aproximado'=>0];
        if($count===null)return $out;
        $ev=DecimalEstoque::scaled((string)$item['saldo_virtual_corte']);$ef=DecimalEstoque::scaled((string)$count['quantidade']);
        if(DecimalEstoque::cmp($ev,'0')<0)throw new \RuntimeException('Fotografia com saldo inválido.');
        $delta=DecimalEstoque::add($ef,$ev==='0'?'0':'-'.$ev);$abs=ltrim($delta,'-');$out['diferenca_quantidade']=DecimalEstoque::format($delta);$out['contagem_referencia_id']=(int)$count['id'];
        $inside=false;$mode=$policy['tolerancia_modo'];
        if($mode==='QUANTIDADE'||($mode==='PERCENTUAL'&&$ev==='0')){
            if($policy['tolerancia_quantidade']!==null)$inside=DecimalEstoque::cmp($abs,DecimalEstoque::scaled($policy['tolerancia_quantidade']))<=0;
        }elseif($mode==='PERCENTUAL')$inside=DecimalEstoque::cmp(DecimalEstoque::mul($abs,'1000000'),DecimalEstoque::mul($ev,DecimalEstoque::scaled($policy['tolerancia_percentual'])))<=0;
        $out['classificacao_tolerancia']=$delta==='0'?'SEM_DIVERGENCIA':($inside?'DENTRO':'FORA');
        if($ev!=='0'){$r=self::rounded(DecimalEstoque::mul($abs,'1000000'),(int)$ev,4);$out['percentual_divergencia']=$r['value'];$out['percentual_aproximado']=(int)$r['aproximado'];}
        if(($item['custo_unitario_corte']??null)!==null){$r=self::rounded(DecimalEstoque::mul($delta,DecimalEstoque::scaled((string)$item['custo_unitario_corte'])),1000000,2);$out['valor_divergencia']=$r['value'];$out['valor_aproximado']=(int)$r['aproximado'];}
        return $out;
    }
}
