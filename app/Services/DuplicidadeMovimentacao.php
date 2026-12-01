<?php
declare(strict_types=1);
namespace Cogran\Services;

/** RN028: aviso não grava; confirmação assina toda a proposta e o estado corrente. */
final class DuplicidadeMovimentacao
{
    public static function confirm(int $actor,string $key,array $context,array $proposal,array $ids,array $policy,string $now,array $input): ?string
    {
        if(!$ids){
            foreach(['confirmar_semelhante','_duplicidade','_expira_duplicidade','justificativa_duplicidade'] as $f)
                if(($input[$f]??'')!=='')throw new ConflitoEdicaoException('O aviso não corresponde ao estado atual. Reabra o formulário.');
            return null;
        }
        $instant=(new \DateTimeImmutable($now,new \DateTimeZone('UTC')))->getTimestamp();
        $expiry=$instant+$policy['validade_confirmacao_segundos'];
        $sign=static fn(int $until):string=>hash_hmac('sha256',json_encode([$actor,['M3_DUP',$context,$proposal,$ids,$policy,$until]],JSON_THROW_ON_ERROR),$key);
        if(($input['confirmar_semelhante']??null)!=='1')throw new PossivelDuplicidadeException(['token'=>$sign($expiry),'expires'=>(string)$expiry,'ids'=>$ids],is_string($proposal[0]??null)?'movimentação':'saída');
        $until=DadosInsumo::integer($input['_expira_duplicidade']??null,1,PHP_INT_MAX);
        if($until<$instant||$until>$expiry||!is_string($input['_duplicidade']??null)||!hash_equals($sign($until),$input['_duplicidade']))
            throw new ConflitoEdicaoException('Confirmação expirada ou dados alterados. Reabra o formulário.');
        return DadosInsumo::text($input,'justificativa_duplicidade',500,true);
    }
}
