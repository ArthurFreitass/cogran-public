<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;

/** Participação explícita dos serviços existentes na transação M6; nunca commit próprio. */
final class LoteImportacao
{
    private static ?\SplObjectStorage $active=null;
    public static function id(PDO $pdo): ?int {return self::$active!==null&&self::$active->contains($pdo)?self::$active[$pdo]:null;}
    public static function run(PDO $pdo,int $id,callable $work)
    {
        if(!$pdo->inTransaction()||$id<1||self::id($pdo)!==null)throw new \LogicException('Contexto de importação inválido.');
        return self::enter($pdo,$id,$work);
    }
    public static function read(PDO $pdo,callable $work)
    {
        if(!$pdo->inTransaction()||self::id($pdo)!==null)throw new \LogicException('Contexto de consulta inválido.');return self::enter($pdo,0,$work);
    }
    public static function assertWritable(PDO $pdo): void {if(self::id($pdo)===0)throw new \LogicException('Consulta M6 não permite gravação operacional.');}
    private static function enter(PDO $pdo,int $id,callable $work)
    {
        if(self::$active===null)self::$active=new \SplObjectStorage();self::$active[$pdo]=$id;
        try{return $work();}finally{self::$active->detach($pdo);}
    }
}
