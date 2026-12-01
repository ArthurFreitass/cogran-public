<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
final class AlertaRepository
{
    public function __construct(private PDO $pdo){}
    public function ready(): bool
    {
        if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite')return (int)$this->pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND name='uk_m7_alerta_ativo'")->fetchColumn()===1;
        $s=$this->pdo->query("SELECT COLUMN_NAME,EXTRA,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='alerta' AND COLUMN_NAME IN ('registro_producao_id','fotografia','chave_ativa')");$c=$s->fetchAll(PDO::FETCH_ASSOC);$generated=false;foreach($c as $column)if($column['COLUMN_NAME']==='chave_ativa')$generated=stripos($column['EXTRA'],'GENERATED')!==false&&stripos($column['GENERATION_EXPRESSION'],'registro_producao_id')!==false&&stripos($column['GENERATION_EXPRESSION'],'RECONHECIDO')!==false;
        $i=$this->pdo->query("SELECT COLUMN_NAME,NON_UNIQUE,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='alerta' AND INDEX_NAME='uk_m7_alerta_ativo'")->fetchAll(PDO::FETCH_ASSOC);
        $constraints=$this->pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='alerta' AND ((CONSTRAINT_NAME='fk_m7_alerta_producao' AND CONSTRAINT_TYPE='FOREIGN KEY') OR (CONSTRAINT_NAME='ck_m7_alerta_producao' AND CONSTRAINT_TYPE='CHECK'))")->fetchAll(PDO::FETCH_COLUMN);
        return count($c)===3&&$generated&&count($constraints)===2&&count($i)===1&&$i[0]['COLUMN_NAME']==='chave_ativa'&&(int)$i[0]['NON_UNIQUE']===0&&$i[0]['SUB_PART']===null;
    }
    public function active(): array {$s=$this->pdo->prepare("SELECT * FROM alerta WHERE situacao IN ('ATIVO','RECONHECIDO') ORDER BY id FOR UPDATE");$s->execute();return $s->fetchAll(PDO::FETCH_ASSOC);}
    public function create(string $type,array $ref,string $now,array $photo): int
    {
        $columns=['tipo','data_hora_inicio','fotografia'];$args=[$type,$now,json_encode($photo,JSON_THROW_ON_ERROR)];
        foreach($ref as $k=>$v){if(!in_array($k,['insumo_id','inventario_id','divergencia_id','solicitacao_ajuste_id','importacao_id','registro_producao_id'],true))throw new \LogicException('Referência inválida.');$columns[]=$k;$args[]=$v;}
        $s=$this->pdo->prepare("INSERT INTO alerta(situacao,".implode(',',$columns).") VALUES('ATIVO',".implode(',',array_fill(0,count($args),'?')).')');$s->execute($args);return (int)$this->pdo->lastInsertId();
    }
    public function close(int $id,string $now): void {$s=$this->pdo->prepare("UPDATE alerta SET situacao='ENCERRADO',data_hora_encerramento=? WHERE id=? AND situacao IN ('ATIVO','RECONHECIDO')");$s->execute([$now,$id]);}
    public function recognize(int $id,int $actor,string $now): bool {$s=$this->pdo->prepare("UPDATE alerta SET situacao='RECONHECIDO',reconhecido_por_id=?,data_hora_reconhecimento=? WHERE id=? AND situacao='ATIVO'");$s->execute([$actor,$now,$id]);return $s->rowCount()===1;}
    public function settingRows(): array {return $this->pdo->query("SELECT * FROM parametro_global WHERE chave IN ('m7_prazo_ajuste_dias','m7_prazo_inventario_dias') ORDER BY chave,vigencia_inicio,id")->fetchAll(PDO::FETCH_ASSOC);}
    public function saveSetting(string $key,int $days,int $actor,string $now): int
    {
        $s=$this->pdo->prepare('UPDATE parametro_global SET vigencia_fim=? WHERE chave=? AND vigencia_fim IS NULL');$s->execute([$now,$key]);
        $s=$this->pdo->prepare('INSERT INTO parametro_global(chave,valor,vigencia_inicio,vigencia_fim,motivo,usuario_id) VALUES(?,?,?,NULL,?,?)');$s->execute([$key,(string)$days,$now,'Prazo explicitamente informado na central de alertas',$actor]);return (int)$this->pdo->lastInsertId();
    }
    public function audit(?int $actor,int $id,string $action,string $now,array $photo,string $entity='alerta'): void
    {
        $s=$this->pdo->prepare("INSERT INTO auditoria(data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado,valores_posteriores,origem) VALUES(?,?,?,?,?,'SUCESSO',?,?)");$s->execute([$now,$actor,$action,$entity,(string)$id,json_encode($photo,JSON_THROW_ON_ERROR),$actor===null?'ROTINA_INTERNA':'WEB']);
    }
}
