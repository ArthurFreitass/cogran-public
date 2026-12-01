<?php
declare(strict_types=1);
namespace Cogran\Services;

/** RF015 puro/reutilizável. Não persiste nível nem produz alerta RF044. */
final class SituacaoEstoqueService
{
    public static function evaluate(string $balance,array $parameters,?string $netConsumption): array
    {
        $out=['nivel'=>'INDEFINIDO','texto'=>'Base de cálculo ausente','icone'=>'?','avisos'=>[],'cmd'=>null,'es'=>null,'pp'=>null,'incoerencia'=>false];
        $saldo=DecimalEstoque::scaled($balance);$min=$parameters['estoque_minimo']??null;
        if($min===null)$out['avisos'][]='Estoque mínimo ausente.';
        $window=$parameters['janela_analise_dias']??null;$security=$parameters['dias_seguranca']??null;$lead=$parameters['prazo_reposicao_dias']??null;
        if($netConsumption===null)$out['avisos'][]='Consumo desconhecido: período sem base suficiente.';
        elseif($window===null||$security===null||$lead===null||$window<1||$security<0||$lead<1)$out['avisos'][]='Parâmetros de reposição ausentes ou inválidos.';
        elseif(DecimalEstoque::cmp(DecimalEstoque::scaled($netConsumption),'0')<0)$out['avisos'][]='Consumo líquido negativo: revise as origens.';
        else{
            $n=DecimalEstoque::scaled($netConsumption);$pp=DecimalEstoque::mul($n,(string)((int)$security+(int)$lead));
            $out['cmd']=DecimalEstoque::ratio($n,(int)$window);$out['pp']=DecimalEstoque::ratio($pp,(int)$window);
            // ERS §8.5: ES = CMD × dias de segurança, sem arredondamento intermediário.
            $out['es']=DecimalEstoque::ratio(DecimalEstoque::mul($n,(string)$security),(int)$window);
            if($n==='0')$out['avisos'][]='Sem consumo no período; cobertura indefinida.';
            $out['incoerencia']=$min!==null&&DecimalEstoque::cmp(DecimalEstoque::mul(DecimalEstoque::scaled($min),(string)$window),$pp)>0;
            if($out['incoerencia'])$out['avisos'][]='Estoque mínimo supera o ponto de pedido.';
        }
        if(DecimalEstoque::cmp($saldo,'0')<=0){$out['nivel']='ZERADO';$out['texto']='Zerado / ruptura';$out['icone']='!';}
        elseif($min!==null&&DecimalEstoque::cmp($saldo,DecimalEstoque::scaled($min))<=0){$out['nivel']='CRITICO';$out['texto']='Crítico';$out['icone']='!';}
        elseif($min===null){$out['texto']='Parâmetro ausente';}
        elseif($out['pp']!==null){$out['nivel']=DecimalEstoque::cmp(DecimalEstoque::mul($saldo,(string)$window),$pp)<=0?'REPOSICAO':'NORMAL';$out['texto']=$out['nivel']==='NORMAL'?'Normal':'Reposição';$out['icone']=$out['nivel']==='NORMAL'?'✓':'↻';}
        return $out;
    }
}
