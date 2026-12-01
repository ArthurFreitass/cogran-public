<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
use Cogran\Services\ParametroGlobalCatalogo;

final class ParametroGlobalRepository
{
    public function __construct(private PDO $pdo){}
    public function active(string $instant): array
    {
        // Fixtures M1 antigas não têm o módulo; no schema MariaDB a tabela é obrigatória.
        if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'&&!(int)$this->pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='parametro_global'")->fetchColumn())return [];
        $keys=array_keys(ParametroGlobalCatalogo::all());$s=$this->pdo->prepare('SELECT id,chave,valor,vigencia_inicio,vigencia_fim,motivo,usuario_id FROM parametro_global WHERE chave IN ('.implode(',',array_fill(0,count($keys),'?')).') AND vigencia_inicio<=? AND (vigencia_fim IS NULL OR vigencia_fim>?) ORDER BY chave,vigencia_inicio,id');$s->execute(array_merge($keys,[$instant,$instant]));return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function latest(string $key): ?array
    {
        ParametroGlobalCatalogo::definition($key);$s=$this->pdo->prepare('SELECT * FROM parametro_global WHERE chave=? ORDER BY vigencia_inicio DESC,id DESC LIMIT 1');$s->execute([$key]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function history(string $key,int $page): array
    {
        ParametroGlobalCatalogo::definition($key);$s=$this->pdo->prepare('SELECT COUNT(*) FROM parametro_global WHERE chave=?');$s->execute([$key]);$total=(int)$s->fetchColumn();$pages=max(1,(int)ceil($total/25));$page=min($page,$pages);$s=$this->pdo->prepare('SELECT p.*,u.nome responsavel FROM parametro_global p JOIN usuario u ON u.id=p.usuario_id WHERE chave=? ORDER BY vigencia_inicio DESC,p.id DESC LIMIT 25 OFFSET '.(($page-1)*25));$s->execute([$key]);return ['rows'=>$s->fetchAll(PDO::FETCH_ASSOC),'page'=>$page,'pages'=>$pages,'total'=>$total];
    }
    public function save(string $key,string $value,string $reason,int $actor,string $now,?array $old): int
    {
        if($old!==null){$s=$this->pdo->prepare('UPDATE parametro_global SET vigencia_fim=? WHERE id=? AND vigencia_fim IS NULL');$s->execute([$now,$old['id']]);if($s->rowCount()!==1)throw new \RuntimeException('Versão de configuração inconsistente.');}
        $s=$this->pdo->prepare('INSERT INTO parametro_global(chave,valor,vigencia_inicio,vigencia_fim,motivo,usuario_id) VALUES(?,?,?,NULL,?,?)');$s->execute([$key,$value,$now,$reason,$actor]);return (int)$this->pdo->lastInsertId();
    }
}
