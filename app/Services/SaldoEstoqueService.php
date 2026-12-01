<?php
declare(strict_types=1);
namespace Cogran\Services;

/** RN003: originais ESTORNADA continuam somando junto de sua compensação. */
final class SaldoEstoqueService
{
    public static function sum(array $rows): string
    {
        $sum='0';
        foreach($rows as $row)if(in_array($row['situacao'],['CONFIRMADA','ESTORNADA'],true))
            $sum=DecimalEstoque::add($sum,DecimalEstoque::mul(DecimalEstoque::scaled((string)$row['quantidade']),(string)(int)$row['sinal']));
        return self::bounded($sum);
    }
    private static function bounded(string $scaled): string
    {
        if(DecimalEstoque::cmp($scaled,'999999999999999')>0||DecimalEstoque::cmp($scaled,'-999999999999999')<0)
            throw new \InvalidArgumentException('Saldo fora da capacidade de armazenamento. Nada foi registrado.');
        return DecimalEstoque::format($scaled);
    }
    public static function after(string $before,string $quantity,int $sign): string
    {
        if(!in_array($sign,[-1,1],true))throw new \LogicException('Sinal de movimentação inválido.');
        if(DecimalEstoque::cmp(DecimalEstoque::scaled($quantity),'0')<=0)throw new \InvalidArgumentException('Informe quantidade maior que zero.');
        $after=DecimalEstoque::add(DecimalEstoque::scaled($before),DecimalEstoque::mul(DecimalEstoque::scaled($quantity),(string)$sign));
        if(DecimalEstoque::cmp($after,'0')<0)throw new \InvalidArgumentException('A movimentação não pode deixar saldo negativo.');
        return self::bounded($after);
    }
}
