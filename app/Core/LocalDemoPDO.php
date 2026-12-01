<?php
declare(strict_types=1);
namespace Cogran\Core;

/** PDO de runtime restrito ao banco fictício. Também verifica statements já preparados. */
final class LocalDemoPDO extends \PDO
{
    private int $expectedPort;
    public function __construct(array $c)
    {
        if(($c['name']??'')!=='cogran_demo'||($c['host']??'')!=='127.0.0.1')throw new \RuntimeException('Destino demonstrativo inválido.');
        $this->expectedPort=(int)$c['port'];
        parent::__construct('mysql:host=127.0.0.1;port='.$c['port'].';dbname=cogran_demo;charset=utf8mb4',$c['username'],$c['password'],[
            self::ATTR_ERRMODE=>self::ERRMODE_EXCEPTION,self::ATTR_DEFAULT_FETCH_MODE=>self::FETCH_ASSOC,self::ATTR_EMULATE_PREPARES=>false,
        ]);
        $this->identity();$this->setAttribute(self::ATTR_STATEMENT_CLASS,[LocalDemoStatement::class,[$this]]);
        $this->exec("SET time_zone = '+00:00'");
    }
    public function identity(): void
    {
        $r=parent::query('SELECT DATABASE() db,VERSION() version,@@port port')->fetch();
        if($r['db']!=='cogran_demo'||!str_starts_with($r['version'],'10.4.32-MariaDB')||(int)$r['port']!==$this->expectedPort)throw new \RuntimeException('Identidade da conexão demonstrativa divergente.');
    }
    public static function validate(string $sql): void
    {
        if(!preg_match('/\A\s*(SELECT|INSERT|UPDATE|DELETE|SET\s+time_zone)\b/i',$sql)||preg_match('/\bcogran\b|\b(?:USE|GRANT|REVOKE|CREATE|ALTER|DROP|TRUNCATE|CALL|OUTFILE|DUMPFILE|LOAD_FILE)\b|;\s*\S/i',$sql))throw new \RuntimeException('Operação fora do runtime demonstrativo.');
        if(preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-zA-Z0-9_]+)`?\s*\./i',$sql,$m))foreach($m[1] as $schema)if(!in_array(strtolower($schema),['cogran_demo','information_schema'],true))throw new \RuntimeException('Referência a outro banco bloqueada.');
        if(preg_match('/\b(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+`?information_schema`?\s*\./i',$sql))throw new \RuntimeException('Escrita em metadados bloqueada.');
    }
    public function guard(string $sql): void {self::validate($sql);$this->identity();}
    public function prepare(string $query,array $options=[]): \PDOStatement|false {$this->guard($query);return parent::prepare($query,$options);}
    public function exec(string $statement): int|false {$this->guard($statement);return parent::exec($statement);}
    public function query(string $query,?int $fetchMode=null,...$args): \PDOStatement|false {$this->guard($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
}
