<?php
declare(strict_types=1);
namespace Cogran\Services;

use InvalidArgumentException;

/** Validação compartilhada M2. Decimais permanecem strings, sem arredondamento. */
final class DadosInsumo
{
    public static function text(array $input,string $key,int $max,bool $required=false): string
    {
        $v=$input[$key]??'';
        if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$v))throw new InvalidArgumentException('Informe texto válido nos campos do cadastro.');
        $v=trim($v);
        if(($required&&$v==='')||mb_strlen($v,'UTF-8')>$max)throw new InvalidArgumentException('Confira os campos obrigatórios e os limites de tamanho.');
        return $v;
    }

    public static function integer($value,int $min,int $max): int
    {
        if(!is_string($value)||!preg_match('/\A[0-9]{1,10}\z/',$value)||(int)$value<$min||(int)$value>$max)throw new InvalidArgumentException('Informe um número inteiro dentro da faixa permitida.');
        return (int)$value;
    }

    public static function decimal($value,int $scale=4): string
    {
        if(!is_string($value)||strlen($value)>80||!preg_match('/\A([0-9]+)(?:[.,]([0-9]+))?\z/',trim($value),$m))throw new InvalidArgumentException('Informe um valor decimal não negativo, sem separador de milhares.');
        $whole=ltrim($m[1],'0');$whole=$whole===''?'0':$whole;$fraction=$m[2]??'';
        if(strlen($whole)>11||strlen($fraction)>$scale)throw new InvalidArgumentException('Valor fora da faixa ou com mais casas decimais que o permitido. Nenhum valor será arredondado.');
        return $whole.'.'.str_pad($fraction,4,'0');
    }

    public static function fields(array $input,array $allowed): void
    {
        if(array_diff(array_keys($input),$allowed))throw new InvalidArgumentException('O formulário contém campos não permitidos.');
    }

    /** DECIMAL armazenado tem escala 4; zeros de armazenamento não mudam precisão física. */
    public static function storedDecimal(string $value,int $precision): string
    {
        $canonical=self::decimal($value);$plain=rtrim(rtrim($canonical,'0'),'.');return self::decimal($plain,$precision);
    }
}
