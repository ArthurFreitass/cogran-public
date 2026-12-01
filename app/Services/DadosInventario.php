<?php
declare(strict_types=1);
namespace Cogran\Services;

/** Validação M4. Não converte quantidades para ponto flutuante. */
final class DadosInventario
{
    public static function note(array $input,string $field,int $max,bool $required=false): string
    {
        $value=$input[$field]??'';
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new \InvalidArgumentException('Informe um texto válido.');
        $value=trim(str_replace(["\r\n","\r"],"\n",$value));
        if(($required&&$value==='')||mb_strlen($value,'UTF-8')>$max)throw new \InvalidArgumentException('Confira o texto obrigatório e seu limite de tamanho.');return $value;
    }
    public static function ids($raw,bool $required=true): array
    {
        if(!is_array($raw)||count($raw)>5000)throw new \InvalidArgumentException('Seleção inválida.');
        $ids=[];foreach($raw as $v)$ids[]=DadosInsumo::integer($v,1,4294967295);
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        if($required&&!$ids)throw new \InvalidArgumentException('Selecione pelo menos uma opção.');return $ids;
    }
    public static function choice($v,array $choices): string
    {
        if(!is_string($v)||!in_array($v,$choices,true))throw new \InvalidArgumentException('Selecione uma opção válida.');return $v;
    }
    public static function signed($v,int $precision): string
    {
        if(!is_string($v))throw new \InvalidArgumentException('Informe a quantidade do ajuste.');
        $v=trim($v);$negative=str_starts_with($v,'-');$hasSign=$negative||str_starts_with($v,'+');$q=DadosInsumo::decimal($hasSign?substr($v,1):$v,$precision);
        if(DecimalEstoque::scaled($q)==='0')throw new \InvalidArgumentException('O ajuste não pode ser zero.');return ($negative?'-':'').$q;
    }
    public static function policy(array $p): array
    {
        $mode=self::choice($p['tolerancia_modo']??null,['NENHUMA','QUANTIDADE','PERCENTUAL']);
        $q=($p['tolerancia_quantidade']??null)===null?null:DadosInsumo::decimal($p['tolerancia_quantidade']);
        $percent=($p['tolerancia_percentual']??null)===null?null:DadosInsumo::decimal($p['tolerancia_percentual']);
        if(($mode==='QUANTIDADE'&&$q===null)||($mode==='PERCENTUAL'&&$percent===null))throw new \InvalidArgumentException('Política de tolerância incompleta.');
        if(!is_bool($p['contagem_cega']??null)||!is_bool($p['exigir_recontagem_fora']??null))throw new \InvalidArgumentException('Política de inventário inválida.');
        return ['versao'=>(int)($p['versao']??1),'contagem_cega'=>$p['contagem_cega'],'tolerancia_modo'=>$mode,'tolerancia_quantidade'=>$q,'tolerancia_percentual'=>$percent,'exigir_recontagem_fora'=>$p['exigir_recontagem_fora']];
    }
    public static function date($raw): ?string
    {
        if($raw===null||$raw==='')return null;
        if(!is_string($raw)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/',$raw)||!($d=\DateTimeImmutable::createFromFormat('!Y-m-d',$raw))||$d->format('Y-m-d')!==$raw)throw new \InvalidArgumentException('Data inválida.');return $raw;
    }
}
