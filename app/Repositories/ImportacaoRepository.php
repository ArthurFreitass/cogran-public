<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

final class ImportacaoRepository
{
    public function __construct(private PDO $pdo) {}
    public function rows(string $sql,array $args=[]): array {$q=$this->pdo->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
    public function assertSchema(): void
    {
        try{$this->rows('SELECT chave_operacao FROM importacao WHERE 1=0');
            if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){
                $column=$this->rows("SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='importacao' AND COLUMN_NAME='chave_operacao'");
                $index=$this->rows("SELECT COLUMN_NAME,NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='importacao' AND INDEX_NAME='uk_importacao_operacao' ORDER BY SEQ_IN_INDEX");
                if(count($column)!==1||strtolower($column[0]['COLUMN_TYPE'])!=='char(64)'||$column[0]['IS_NULLABLE']!=='YES'||count($index)!==1||$index[0]['COLUMN_NAME']!=='chave_operacao'||(int)$index[0]['NON_UNIQUE']!==0)throw new \RuntimeException('Estrutura M6 incompatível ou parcial.');
            }
        }catch(\Throwable $e){throw new \RuntimeException('M6 aguarda implantação manual da extensão revisada. Nenhuma migração automática foi executada.',503);}
    }
    public function attempt(int $actor,array $meta,string $status,int $accepted,int $rejected,?string $reason,string $operation): int
    {
        $q=$this->pdo->prepare('INSERT INTO importacao(tipo,formato,nome_arquivo,hash_arquivo,versao_modelo,modo,situacao,total_lidas,total_aceitas,total_rejeitadas,justificativa_reimportacao,usuario_id,data_hora,chave_operacao) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$meta['tipo'],$meta['formato'],$meta['nome'],$meta['hash'],$meta['versao'],'ATOMICO',$status,$accepted+$rejected,$accepted,$rejected,$reason,$actor,gmdate('Y-m-d H:i:s'),$operation]);return (int)$this->pdo->lastInsertId();
    }
    public function finish(int $id,int $count): void {$q=$this->pdo->prepare("UPDATE importacao SET situacao='CONFIRMADA',total_lidas=?,total_aceitas=?,total_rejeitadas=0 WHERE id=?");$q->execute([$count,$count,$id]);}
    public function errors(int $id,array $errors): void
    {
        $q=$this->pdo->prepare('INSERT INTO importacao_erro(importacao_id,numero_linha,coluna,motivo,severidade) VALUES(?,?,?,?,?)');
        foreach($errors as $e)$q->execute([$id,$e['linha'],$e['coluna'],mb_substr($e['motivo'],0,255,'UTF-8'),$e['severidade']??'ERRO']);
    }
    public function detail(int $id): array
    {
        $r=$this->rows('SELECT id,tipo,formato,nome_arquivo,hash_arquivo,versao_modelo,modo,situacao,total_lidas,total_aceitas,total_rejeitadas,justificativa_reimportacao,usuario_id,data_hora FROM importacao WHERE id=?',[$id]);if(!$r)throw new \OutOfBoundsException('Importação não encontrada.');
        return ['importacao'=>$r[0],'erros'=>$this->rows('SELECT numero_linha,coluna,motivo,severidade FROM importacao_erro WHERE importacao_id=? ORDER BY numero_linha,id',[$id]),
            'movimentos'=>$this->rows('SELECT id,insumo_id,quantidade,sinal,origem_registro,situacao FROM movimentacao WHERE importacao_id=? ORDER BY id',[$id]),
            'contagens'=>$this->rows('SELECT id,inventario_item_id,versao FROM contagem_fisica WHERE importacao_id=? ORDER BY id',[$id]),
            'efetivos'=>$this->rows('SELECT id,insumo_id,fonte FROM consumo_efetivo WHERE importacao_id=? ORDER BY id',[$id])];
    }
    public function history(array $in): array
    {
        \Cogran\Services\DadosInsumo::fields($in,['tipo','situacao','usuario_id','data_inicio','data_fim','pagina']);$where=[];$args=[];
        foreach(['tipo'=>array_keys(\Cogran\Services\ModeloImportacao::catalog()),'situacao'=>['CONFIRMADA','CANCELADA','FALHA','REVERTIDA']] as $k=>$allowed)if(($in[$k]??'')!==''){$where[]=$k.'=?';$args[]=\Cogran\Services\DadosInventario::choice($in[$k],$allowed);}
        if(($in['usuario_id']??'')!==''){$where[]='usuario_id=?';$args[]=\Cogran\Services\DadosInsumo::integer($in['usuario_id'],1,4294967295);}
        foreach(['data_inicio'=>'>=','data_fim'=>'<='] as $k=>$op)if(($in[$k]??'')!==''){$where[]='data_hora'.$op.'?';$args[]=\Cogran\Services\DadosConsumo::date($in[$k]).($k==='data_fim'?' 23:59:59':' 00:00:00');}
        $w=$where?' WHERE '.implode(' AND ',$where):'';$total=(int)$this->rows('SELECT COUNT(*) n FROM importacao'.$w,$args)[0]['n'];$pages=max(1,(int)ceil($total/50));$page=min($pages,\Cogran\Services\DadosInsumo::integer($in['pagina']??'1',1,1000000));
        $recusas=[];
        if(($in['situacao']??'')===''||$in['situacao']==='FALHA'){
            $rw=["acao='IMPORTACAO_ARQUIVO_RECUSADO'"];$ra=[];
            if(($in['usuario_id']??'')!==''){$rw[]='usuario_id=?';$ra[]=$in['usuario_id'];}
            foreach(['data_inicio'=>'>=','data_fim'=>'<='] as $k=>$op)if(($in[$k]??'')!==''){$rw[]='data_hora_utc'.$op.'?';$ra[]=$in[$k].($k==='data_fim'?' 23:59:59':' 00:00:00');}
            foreach($this->rows('SELECT id,usuario_id,data_hora_utc,valores_posteriores FROM auditoria WHERE '.implode(' AND ',$rw).' ORDER BY id DESC LIMIT 50',$ra) as $event){$d=json_decode($event['valores_posteriores'],true,16,JSON_THROW_ON_ERROR);if(($in['tipo']??'')===''||$d['tipo']===$in['tipo'])$recusas[]=['id'=>$event['id'],'usuario_id'=>$event['usuario_id'],'data_hora_utc'=>$event['data_hora_utc'],'nome'=>$d['nome'],'tipo'=>$d['tipo'],'motivo'=>$d['motivo'],'hash_arquivo'=>$d['hash_arquivo']];}
        }
        return ['items'=>$this->rows('SELECT id,tipo,formato,nome_arquivo,situacao,total_lidas,total_aceitas,total_rejeitadas,usuario_id,data_hora FROM importacao'.$w.' ORDER BY data_hora DESC,id DESC LIMIT 50 OFFSET '.(($page-1)*50),$args),'page'=>$page,'pages'=>$pages,'total'=>$total,'recusas'=>$recusas];
    }
}
