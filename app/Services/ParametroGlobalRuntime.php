<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;
use Cogran\Repositories\ParametroGlobalRepository;

/** Sem cache persistente: vigências UTC semiabertas [início,fim). */
final class ParametroGlobalRuntime
{
    public static function values(PDO $pdo,?string $instant=null): array
    {
        $out=[];foreach((new ParametroGlobalRepository($pdo))->active($instant??gmdate('Y-m-d H:i:s')) as $r){
            if(isset($out[$r['chave']]))throw new \RuntimeException('Configuração global sobreposta. Informe o responsável.',503);
            try{$v=ParametroGlobalCatalogo::value($r['chave'],(string)$r['valor']);}catch(\InvalidArgumentException $e){throw new \RuntimeException('Configuração global inválida. Informe o responsável.',503);}$out[$r['chave']]=$v;
        }return $out;
    }
    public static function auth(PDO $pdo,array $base,?string $instant=null): array
    {
        $v=self::values($pdo,$instant);if(isset($v['inatividade_segundos'])&&!(new \Cogran\Repositories\SessaoRepository($pdo))->snapshotReady())throw new \RuntimeException('A política de sessão configurada exige a atualização de segurança M9.',503);foreach(['inatividade_segundos','senha_minima','historico_senhas'] as $k)if(isset($v[$k]))$base[$k]=(int)$v[$k];
        if($base['inatividade_segundos']>$base['duracao_maxima_segundos'])throw new \RuntimeException('Tempo de sessão incompatível com a duração máxima.',503);return $base;
    }
    public static function movement(PDO $pdo,array $base,?string $instant=null): array
    {
        $v=self::values($pdo,$instant);foreach(['retroatividade_dias','janela_duplicidade_segundos'] as $k)if(isset($v[$k]))$base[$k]=(int)$v[$k];return DadosMovimentacao::policy($base);
    }
    public static function inventory(PDO $pdo,array $base,?string $instant=null): array
    {
        $v=self::values($pdo,$instant);if(isset($v['tolerancia_divergencia_percentual'])){$base['tolerancia_modo']='PERCENTUAL';$base['tolerancia_percentual']=$v['tolerancia_divergencia_percentual'];$base['tolerancia_quantidade']=null;}return DadosInventario::policy($base);
    }
    public static function imports(PDO $pdo,array $base): array
    {
        $v=self::values($pdo);if(isset($v['importacao_max_bytes']))$base['max_bytes']=min($base['max_bytes'],(int)$v['importacao_max_bytes']);return $base;
    }
}
