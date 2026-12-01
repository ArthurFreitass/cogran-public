<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
use Cogran\Services\AuditoriaApresentacao;

final class AuditoriaConsultaRepository
{
    public function __construct(private PDO $pdo){}
    private function where(array $f,?array $allowed): array
    {
        $w=['a.data_hora_utc>=?','a.data_hora_utc<?'];$args=[$f['inicio_utc'],$f['fim_utc']];
        foreach(['usuario_id','entidade','acao','resultado','entidade_id'] as $k)if($f[$k]!==null&&$f[$k]!==''){$w[]='a.'.$k.'=?';$args[]=$f[$k];}
        foreach([$allowed,$f['modulo']!==''?AuditoriaApresentacao::modules()[$f['modulo']]:null] as $set)if($set!==null){$w[]='a.entidade IN('.implode(',',array_fill(0,count($set),'?')).')';$args=array_merge($args,$set);}
        return [' WHERE '.implode(' AND ',$w),$args];
    }
    public function options(?array $allowed): array
    {
        $where=$allowed===null?'':' WHERE a.entidade IN('.implode(',',array_fill(0,count($allowed),'?')).')';
        $s=$this->pdo->prepare('SELECT DISTINCT u.id,u.nome FROM auditoria a JOIN usuario u ON u.id=a.usuario_id'.$where.' ORDER BY u.nome,u.id LIMIT 501');$s->execute($allowed??[]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function page(array $f,?array $allowed,bool $all=false): array
    {
        [$w,$a]=$this->where($f,$allowed);$s=$this->pdo->prepare('SELECT COUNT(*) FROM auditoria a'.$w);$s->execute($a);$total=(int)$s->fetchColumn();
        if($all&&$total>10000)throw new \InvalidArgumentException('Restrinja os filtros para exportar até 10.000 eventos.');
        $pages=max(1,(int)ceil($total/25));$page=min($f['pagina'],$pages);$column=$f['ordem']==='id'?'a.id':'a.data_hora_utc';$direction=$f['direcao'];
        $payload='';if($all){
            $length=$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'LENGTH':'OCTET_LENGTH';
            $s=$this->pdo->prepare('SELECT COALESCE(SUM(COALESCE('.$length.'(a.valores_anteriores),0)+COALESCE('.$length.'(a.valores_posteriores),0)),0) FROM auditoria a'.$w);$s->execute($a);
            if((int)$s->fetchColumn()>2097152)throw new \InvalidArgumentException('Detalhamento acima do limite de exportação. Restrinja os filtros.');
            $payload=',a.valores_anteriores,a.valores_posteriores';
        }
        $s=$this->pdo->prepare('SELECT a.id,a.data_hora_utc,a.usuario_id,u.nome responsavel,a.acao,a.entidade,a.entidade_id,a.resultado'.$payload.' FROM auditoria a LEFT JOIN usuario u ON u.id=a.usuario_id'.$w.' ORDER BY '.$column.' '.$direction.',a.id '.$direction.' LIMIT '.($all?'10000':('25 OFFSET '.(($page-1)*25))));$s->execute($a);return ['rows'=>$s->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages];
    }
    public function detail(int $id,?array $allowed): ?array
    {
        $length=$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'LENGTH':'OCTET_LENGTH';$w=' WHERE a.id=?';$args=[$id];
        if($allowed!==null){$w.=' AND a.entidade IN('.implode(',',array_fill(0,count($allowed),'?')).')';$args=array_merge($args,$allowed);}
        $s=$this->pdo->prepare('SELECT a.id,a.data_hora_utc,a.usuario_id,u.nome responsavel,a.acao,a.entidade,a.entidade_id,a.resultado,CASE WHEN '.$length.'(a.valores_anteriores)<=32768 THEN a.valores_anteriores ELSE NULL END valores_anteriores,CASE WHEN '.$length.'(a.valores_posteriores)<=32768 THEN a.valores_posteriores ELSE NULL END valores_posteriores FROM auditoria a LEFT JOIN usuario u ON u.id=a.usuario_id'.$w);$s->execute($args);return $s->fetch(PDO::FETCH_ASSOC)?:null;
    }
}
