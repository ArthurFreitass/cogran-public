<?php
declare(strict_types=1);
namespace Cogran\Services;

final class DadosConsumo
{
    public static function number($v,int $scale,int $integers,bool $zero=true): string
    {
        if(!is_string($v)&&!is_int($v))throw new \InvalidArgumentException('Informe um número válido.');$v=str_replace(',','.',trim((string)$v));
        if(!preg_match('/\A\d{1,'.$integers.'}'.($scale?'(?:\.\d{1,'.$scale.'})?':'').'\z/',$v))throw new \InvalidArgumentException('Número fora do limite ou da precisão permitida.');
        $n=DecimalConsumo::scaled($v,$scale);if(!$zero&&$n==='0')throw new \InvalidArgumentException('O valor deve ser maior que zero.');return DecimalConsumo::format($n,$scale);
    }
    public static function date($v): string
    {
        if(!is_string($v)||!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$v))throw new \InvalidArgumentException('Data inválida.');$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('America/Sao_Paulo'));
        if(!$d||$d->format('Y-m-d')!==$v)throw new \InvalidArgumentException('Data inválida.');return $v;
    }
    public static function today(): string {return (new \DateTimeImmutable('now',new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');}
    public static function production(array $in): array
    {
        $date=self::date($in['data_processamento']??null);if($date>self::today())throw new \InvalidArgumentException('Data de processamento futura não permitida.');
        $qty=DadosInsumo::integer($in['quantidade_aves']??null,1,4294967295);$weight=self::number($in['peso_medio']??null,3,5,false);
        $base=DadosInventario::choice($in['base_peso']??null,['VIVO','PROCESSADO']);$total=($in['peso_total']??'')===''?null:self::number($in['peso_total'],3,12,false);
        $tolerance=self::number($in['tolerancia_peso_percentual']??null,2,3);$suggested=DecimalConsumo::product((string)$qty,$weight,3);
        if(strlen(explode('.',$suggested)[0])>12)throw new \InvalidArgumentException('Peso total calculado excede o limite.');
        $diff=$total===null?'0':DecimalEstoque::add(DecimalConsumo::scaled($total),'-'.DecimalConsumo::scaled($suggested));$percent=DecimalConsumo::divide(DecimalConsumo::format(ltrim($diff,'-')),$suggested,6);$percent=DecimalConsumo::product($percent??'0','100',6);
        $extra=[];if(isset($in['adicionais'])){if(!is_array($in['adicionais'])||count($in['adicionais'])>20)throw new \InvalidArgumentException('Informe no máximo20 campos adicionais.');foreach($in['adicionais'] as $row){if(!is_array($row))throw new \InvalidArgumentException('Campo adicional inválido.');DadosInsumo::fields($row,['rotulo','valor']);if(($row['rotulo']??'')===''&&($row['valor']??'')==='')continue;$name=DadosInsumo::text($row,'rotulo',60,true);if(preg_match('/senha|token|cookie|hash|credencial|sess[aã]o/iu',$name))throw new \InvalidArgumentException('Campos adicionais não podem conter credenciais ou dados de sessão.');if(isset($extra[$name]))throw new \InvalidArgumentException('Rótulo adicional duplicado.');$extra[$name]=DadosInsumo::text($row,'valor',300,true);}}
        return ['data_processamento'=>$date,'quantidade_aves'=>$qty,'peso_medio'=>$weight,'base_peso'=>$base,'peso_total'=>$total,
            'informacoes_adicionais'=>json_encode(['observacao'=>DadosInventario::note($in,'observacao',1000),'adicionais'=>$extra,'tolerancia_peso_percentual'=>$tolerance,'peso_sugerido'=>$suggested,'aviso_peso'=>DecimalEstoque::cmp(DecimalConsumo::scaled($percent),DecimalConsumo::scaled($tolerance))>0],JSON_THROW_ON_ERROR)];
    }
}
