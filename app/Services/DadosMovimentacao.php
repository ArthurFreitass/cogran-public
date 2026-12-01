<?php
declare(strict_types=1);
namespace Cogran\Services;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class DadosMovimentacao
{
    public static function id($raw): int
    {
        if(!is_string($raw)||!preg_match('/\A[0-9]{1,19}\z/',$raw))throw new InvalidArgumentException('Identificador inválido.');
        $value=ltrim($raw,'0');$limit=(string)PHP_INT_MAX;
        if($value===''||strlen($value)>strlen($limit)||(strlen($value)===strlen($limit)&&strcmp($value,$limit)>0))throw new InvalidArgumentException('Identificador inválido.');
        return (int)$value;
    }
    public static function document($raw): string
    {
        $value=DadosInsumo::text(['documento'=>$raw],'documento',60,true);
        $value=mb_strtoupper(preg_replace('/ +/u',' ',$value),'UTF-8');
        if(mb_strlen($value,'UTF-8')>60)throw new InvalidArgumentException('Documento deve ter até 60 caracteres.');
        return $value;
    }
    public static function occurrence($raw,string $now,array $policy): string
    {
        $zone=new DateTimeZone($policy['timezone']);
        $value=DadosInsumo::text(['ocorrencia'=>$raw],'ocorrencia',16,true);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$zone);
        if(!$date||$date->format('Y-m-d\TH:i')!==$value)throw new InvalidArgumentException('Informe data e hora de ocorrência válidas.');
        $instant=new DateTimeImmutable($now,new DateTimeZone('UTC'));
        if($date>$instant)throw new InvalidArgumentException('A ocorrência não pode estar no futuro.');
        $start=$instant->setTimezone($zone)->setTime(0,0)->modify('-'.$policy['retroatividade_dias'].' days');
        if($date<$start)throw new InvalidArgumentException('Ocorrência fora do limite configurado. Exceções dependem de política autorizada.');
        if($policy['fechado_ate']!==null&&$date->format('Y-m-d')<=$policy['fechado_ate'])
            throw new InvalidArgumentException('Período fechado para lançamentos. Nenhuma entrada foi registrada.');
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    public static function policy(array $policy): array
    {
        if(($policy['timezone']??null)!=='America/Sao_Paulo'||!is_int($policy['retroatividade_dias']??null)||$policy['retroatividade_dias']<0||$policy['retroatividade_dias']>3660)
            throw new \RuntimeException('Política de movimentação indisponível.');
        $closed=$policy['fechado_ate']??null;
        if($closed!==null){$d=is_string($closed)?DateTimeImmutable::createFromFormat('!Y-m-d',$closed):false;
            if(!$d||$d->format('Y-m-d')!==$closed)throw new \RuntimeException('Política de fechamento inválida.');}
        $window=$policy['janela_duplicidade_segundos']??300;$ttl=$policy['validade_confirmacao_segundos']??300;
        if(!is_int($window)||$window<1||$window>86400||!is_int($ttl)||$ttl<30||$ttl>900)throw new \RuntimeException('Política de confirmação indisponível.');
        return ['timezone'=>$policy['timezone'],'retroatividade_dias'=>$policy['retroatividade_dias'],'fechado_ate'=>$closed,'janela_duplicidade_segundos'=>$window,'validade_confirmacao_segundos'=>$ttl];
    }
}
