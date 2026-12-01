<?php
declare(strict_types=1);
namespace Cogran\Core;
final class LocalDemoStatement extends \PDOStatement
{
    protected function __construct(private LocalDemoPDO $connection){}
    public function execute(?array $params=null): bool {$this->connection->guard($this->queryString);return parent::execute($params);}
}
