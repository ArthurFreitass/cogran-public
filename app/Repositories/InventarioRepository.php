<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
use Cogran\Services\EstruturaInventarioPendenteException;

final class InventarioRepository
{
    public function __construct(private PDO $pdo) {}
    public function rows(string $sql,array $args=[]): array {$s=$this->pdo->prepare($sql);$s->execute($args);return $s->fetchAll();}
    public function execute(string $sql,array $args=[]): void {$s=$this->pdo->prepare($sql);$s->execute($args);}
    public function assertSchema(): void
    {
        try{
            $this->rows('SELECT chave_abertura,assinatura_abertura,politica_snapshot FROM inventario WHERE 1=0');
            $this->rows('SELECT codigo_corte,nome_corte,categoria_id_corte,categoria_nome_corte,unidade_sigla_corte,casas_decimais_corte,custo_unitario_corte,custo_id_corte,movimento_corte_id FROM inventario_item WHERE 1=0');
            $this->rows('SELECT contagem_referencia_id,percentual_aproximado,valor_aproximado FROM divergencia WHERE 1=0');
            $this->rows('SELECT chave_solicitacao,assinatura_solicitacao,justificativa_quantidade,codigo_insumo_solicitado,nome_insumo_solicitado,unidade_sigla_solicitada,casas_decimais_solicitadas,divergencia_pendente_id FROM solicitacao_ajuste WHERE 1=0');
            if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){
                $r=$this->rows("SELECT COUNT(*) n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN('trg_m4_item_insert','trg_m4_item_update','trg_m4_item_delete','trg_m4_inventario_delete','trg_m4_responsavel_insert','trg_m4_responsavel_update','trg_m4_responsavel_delete','trg_m4_inventario_update','trg_m4_contagem_insert','trg_m4_divergencia_insert','trg_m4_divergencia_update','trg_ajuste_update')");
                if((int)$r[0]['n']!==12)throw new \RuntimeException('Proteções M4 ausentes.');
                $r=$this->rows("SELECT COUNT(*) n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND NON_UNIQUE=0 AND SEQ_IN_INDEX=1 AND ((TABLE_NAME='inventario' AND INDEX_NAME='uk_inventario_abertura') OR (TABLE_NAME='solicitacao_ajuste' AND INDEX_NAME IN('uk_ajuste_requisicao','uk_ajuste_divergencia_pendente')))");
                if((int)$r[0]['n']!==3)throw new \RuntimeException('Unicidade M4 ausente.');
                $r=$this->rows("SELECT COUNT(*) n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='divergencia' AND ((COLUMN_NAME='percentual_divergencia' AND NUMERIC_PRECISION>=21 AND NUMERIC_SCALE=4) OR (COLUMN_NAME='valor_divergencia' AND NUMERIC_PRECISION>=30 AND NUMERIC_SCALE=2))");
                if((int)$r[0]['n']!==2)throw new \RuntimeException('Precisão M4 insuficiente.');
            }
        }catch(\Throwable $e){throw new EstruturaInventarioPendenteException('O controle de inventário aguarda liberação da estrutura do ambiente.',0,$e);}
    }
    public function byId(int $id,bool $lock=false): array
    {
        $r=$this->rows('SELECT id,tipo,situacao,escopo_tipo,categoria_id,data_hora_corte,motivo,criado_por_id,criado_em,concluido_por_id,concluido_em,politica_snapshot FROM inventario WHERE id=?'.($lock?' FOR UPDATE':''),[$id]);
        if(!$r)throw new \OutOfBoundsException('Inventário não encontrado.');return $r[0];
    }
    public function opening(string $key): ?array {return $this->rows('SELECT id,assinatura_abertura FROM inventario WHERE chave_abertura=? FOR UPDATE',[$key])[0]??null;}
    public function items(int $id,bool $money=true): array
    {
        return $this->rows('SELECT id,inventario_id,insumo_id,saldo_virtual_corte,codigo_corte,nome_corte,categoria_id_corte,categoria_nome_corte,unidade_sigla_corte,casas_decimais_corte,movimento_corte_id,custo_id_corte'.($money?',custo_unitario_corte':'').' FROM inventario_item WHERE inventario_id=? ORDER BY insumo_id',[$id]);
    }
    public function counts(int $id): array {return $this->rows('SELECT c.id,c.inventario_item_id,c.versao,c.quantidade,c.observacao,c.contador_id,c.data_hora_contagem FROM contagem_fisica c JOIN inventario_item i ON i.id=c.inventario_item_id WHERE i.inventario_id=? ORDER BY c.inventario_item_id,c.versao',[$id]);}
    public function responsible(int $id): array {return $this->rows('SELECT usuario_id FROM inventario_responsavel WHERE inventario_id=? ORDER BY usuario_id',[$id]);}
    public function catalogs(): array
    {
        return ['categories'=>$this->rows('SELECT id,nome FROM categoria WHERE ativo=1 ORDER BY nome,id'),
            'items'=>$this->rows('SELECT i.id,i.codigo,i.nome,i.categoria_id,u.sigla FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE i.ativo=1 AND u.ativo=1 ORDER BY i.nome,i.id'),
            'people'=>$this->rows("SELECT u.id,u.nome FROM usuario u JOIN cargo c ON c.id=u.cargo_id JOIN cargo_permissao cp ON cp.cargo_id=c.id JOIN permissao p ON p.id=cp.permissao_id WHERE u.ativo=1 AND c.ativo=1 AND p.codigo='realizar_inventario' AND cp.escopo IS NULL ORDER BY u.nome,u.id")];
    }
    public function selected(string $scope,?int $category,array $ids): array
    {
        $where='i.ativo=1 AND u.ativo=1';$args=[];
        if($scope==='CATEGORIA'){$where.=' AND i.categoria_id=? AND ca.ativo=1';$args[]=$category;}
        elseif($scope==='LISTA'){$where.=' AND i.id IN('.implode(',',array_fill(0,count($ids),'?')).')';$args=$ids;}
        return $this->rows('SELECT i.id,i.codigo,i.nome,i.categoria_id,ca.nome categoria_nome,u.sigla,u.casas_decimais FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id JOIN categoria ca ON ca.id=i.categoria_id WHERE '.$where.' ORDER BY i.id FOR UPDATE',$args);
    }
    public function overlapping(array $ids): bool
    {
        return (bool)$this->rows("SELECT it.id FROM inventario_item it JOIN inventario v ON v.id=it.inventario_id WHERE v.situacao IN('ABERTO','EM_CONTAGEM') AND it.insumo_id IN(".implode(',',array_fill(0,count($ids),'?')).') ORDER BY it.insumo_id FOR UPDATE',$ids);
    }
    public function cost(int $id,string $date): ?array
    {
        $r=$this->rows('SELECT id,custo_unitario FROM insumo_custo WHERE insumo_id=? AND vigencia_inicio<=? AND (vigencia_fim IS NULL OR vigencia_fim>=?) ORDER BY id FOR UPDATE',[$id,$date,$date]);
        if(count($r)>1)throw new \InvalidArgumentException('Há custos com vigências sobrepostas. Corrija o cadastro antes do corte.');return $r[0]??null;
    }
    public function create(array $v,array $people,array $items): int
    {
        $fields=array_keys($v);$this->execute('INSERT INTO inventario('.implode(',',$fields).') VALUES('.implode(',',array_fill(0,count($fields),'?')).')',array_values($v));$id=(int)$this->pdo->lastInsertId();
        foreach($people as $person)$this->execute('INSERT INTO inventario_responsavel(inventario_id,usuario_id) VALUES(?,?)',[$id,$person]);
        foreach($items as $it){$it=['inventario_id'=>$id]+$it;$this->execute('INSERT INTO inventario_item('.implode(',',array_keys($it)).') VALUES('.implode(',',array_fill(0,count($it),'?')).')',array_values($it));}return $id;
    }
    public function search(array $f,int $page): array
    {
        $w=[];$a=[];
        foreach(['tipo','situacao'] as $k)if(($f[$k]??'')!==''){$w[]='v.'.$k.'=?';$a[]=$f[$k];}
        if(isset($f['responsavel_id'])){$w[]='EXISTS(SELECT 1 FROM inventario_responsavel rr WHERE rr.inventario_id=v.id AND rr.usuario_id=?)';$a[]=$f['responsavel_id'];}
        if(isset($f['insumo_id'])){$w[]='EXISTS(SELECT 1 FROM inventario_item ii WHERE ii.inventario_id=v.id AND ii.insumo_id=?)';$a[]=$f['insumo_id'];}
        foreach(['inicio'=>'>=','fim'=>'<'] as $k=>$op)if(isset($f[$k])){$w[]='v.data_hora_corte'.$op.'?';$a[]=$f[$k];}
        $where=$w?' WHERE '.implode(' AND ',$w):'';$total=(int)$this->rows('SELECT COUNT(*) n FROM inventario v'.$where,$a)[0]['n'];$pages=max(1,(int)ceil($total/20));$page=min($pages,$page);$offset=($page-1)*20;
        $rows=$this->rows('SELECT v.id,v.tipo,v.situacao,v.escopo_tipo,v.data_hora_corte,v.criado_por_id,(SELECT COUNT(*) FROM inventario_item i WHERE i.inventario_id=v.id) itens FROM inventario v'.$where.' ORDER BY v.id DESC LIMIT 20 OFFSET '.$offset,$a);return compact('rows','total','pages','page');
    }
    public function transition(int $id,string $state,?int $actor=null,?string $now=null): void {$this->execute('UPDATE inventario SET situacao=?,concluido_por_id=?,concluido_em=? WHERE id=?',[$state,$actor,$now,$id]);}
    public function saveCount(int $item,int $version,string $quantity,string $note,int $actor,string $now): int
    {
        \Cogran\Services\LoteImportacao::assertWritable($this->pdo);
        $this->execute('INSERT INTO contagem_fisica(inventario_item_id,versao,quantidade,observacao,contador_id,data_hora_contagem,importacao_id) VALUES(?,?,?,?,?,?,?)',[$item,$version,$quantity,$note===''?null:$note,$actor,$now,\Cogran\Services\LoteImportacao::id($this->pdo)]);return (int)$this->pdo->lastInsertId();
    }
    public function saveDivergence(int $item,array $data): int
    {
        $data=['inventario_item_id'=>$item]+$data;$this->execute('INSERT INTO divergencia('.implode(',',array_keys($data)).') VALUES('.implode(',',array_fill(0,count($data),'?')).')',array_values($data));return (int)$this->pdo->lastInsertId();
    }
    public function causes(): array {return $this->rows('SELECT id,nome FROM causa_divergencia WHERE ativo=1 ORDER BY nome,id');}
    private function divergenceColumns(bool $money): string
    {
        return 'd.id,d.inventario_item_id,d.classificacao_tolerancia,d.situacao_tratamento,d.diferenca_quantidade,d.percentual_divergencia,d.percentual_aproximado,d.contagem_referencia_id,d.causa_divergencia_id,d.classificado_por_id,d.classificado_em,it.inventario_id,it.insumo_id,it.codigo_corte,it.nome_corte,it.categoria_id_corte,it.categoria_nome_corte,it.unidade_sigla_corte,it.casas_decimais_corte,it.saldo_virtual_corte,it.movimento_corte_id,v.data_hora_corte,v.situacao inventario_situacao,v.politica_snapshot,c.quantidade quantidade_fisica,c.versao versao_contagem,ca.nome causa'.($money?',d.valor_divergencia,d.valor_aproximado,it.custo_unitario_corte,it.custo_id_corte':'');
    }
    private function divergenceFrom(): string {return ' FROM divergencia d JOIN inventario_item it ON it.id=d.inventario_item_id JOIN inventario v ON v.id=it.inventario_id LEFT JOIN contagem_fisica c ON c.id=d.contagem_referencia_id LEFT JOIN causa_divergencia ca ON ca.id=d.causa_divergencia_id';}
    public function divergence(int $id,bool $money,bool $lock=false): array
    {
        $r=$this->rows('SELECT '.$this->divergenceColumns($money).$this->divergenceFrom().' WHERE d.id=?'.($lock?' FOR UPDATE':''),[$id]);if(!$r)throw new \OutOfBoundsException('Divergência não encontrada.');return $r[0];
    }
    public function divergences(array $f,int $page,bool $money): array
    {
        $w=[];$a=[];
        foreach(['inventario_id'=>'it.inventario_id','insumo_id'=>'it.insumo_id','categoria_id'=>'it.categoria_id_corte','tolerancia'=>'d.classificacao_tolerancia','tratamento'=>'d.situacao_tratamento'] as $key=>$col)if(isset($f[$key])){$w[]=$col.'=?';$a[]=$f[$key];}
        foreach(['inicio'=>'>=','fim'=>'<'] as $key=>$op)if(isset($f[$key])){$w[]='v.data_hora_corte'.$op.'?';$a[]=$f[$key];}
        $where=$w?' WHERE '.implode(' AND ',$w):'';$total=(int)$this->rows('SELECT COUNT(*) n'.$this->divergenceFrom().$where,$a)[0]['n'];$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
        $orders=['id'=>'d.id DESC','percentual'=>'d.percentual_divergencia DESC,d.id DESC','quantidade'=>'ABS(d.diferenca_quantidade) DESC,d.id DESC'];if($money)$orders['valor']='ABS(d.valor_divergencia) DESC,d.id DESC';
        $rows=$this->rows('SELECT '.$this->divergenceColumns($money).$this->divergenceFrom().$where.' ORDER BY '.$orders[$f['ordem']??'id'].' LIMIT 20 OFFSET '.(($page-1)*20),$a);return compact('rows','total','page','pages');
    }
    public function classify(int $id,int $cause,int $actor,string $now): void {$this->execute('UPDATE divergencia SET causa_divergencia_id=?,classificado_por_id=?,classificado_em=? WHERE id=?',[$cause,$actor,$now,$id]);}
    public function treatment(int $id,string $state): void {$this->execute('UPDATE divergencia SET situacao_tratamento=? WHERE id=?',[$state,$id]);}
    public function previous(int $inventory,int $item,bool $money): ?array
    {
        return $this->rows("SELECT it.inventario_id,it.codigo_corte,it.nome_corte,it.unidade_sigla_corte,it.saldo_virtual_corte,it.movimento_corte_id,v.data_hora_corte,c.quantidade quantidade_fisica,d.diferenca_quantidade".($money?',d.valor_divergencia':'')." FROM inventario_item it JOIN inventario v ON v.id=it.inventario_id LEFT JOIN divergencia d ON d.inventario_item_id=it.id LEFT JOIN contagem_fisica c ON c.id=d.contagem_referencia_id WHERE it.insumo_id=? AND v.id<? AND v.situacao='ENCERRADO' ORDER BY v.id DESC LIMIT 1",[$item,$inventory])[0]??null;
    }
    public function periodMovements(int $item,int $start,int $end,?int $actor): array
    {
        $args=[$item,$start,$end];if($actor!==null)$args[]=$actor;
        return $this->rows('SELECT m.id,m.sinal,m.quantidade,m.situacao,m.eh_estorno,m.data_hora_registro,m.movimentacao_referencia_id,m.usuario_id,t.codigo tipo FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.insumo_id=? AND m.id>? AND m.id<=?'.($actor===null?'':' AND m.usuario_id=?').' ORDER BY m.id',$args);
    }
    public function inventoryDivergences(int $id,bool $money): array {return $this->rows('SELECT '.$this->divergenceColumns($money).$this->divergenceFrom().' WHERE it.inventario_id=? ORDER BY it.insumo_id',[$id]);}
    public function events(string $entity,int $id): array {return $this->rows('SELECT id,data_hora_utc,usuario_id,acao,valores_anteriores,valores_posteriores FROM auditoria WHERE entidade=? AND entidade_id=? ORDER BY id',[$entity,(string)$id]);}
    /** Uma linha por evento, em cronologia UTC; ID desempata horários iguais. */
    public function adjustmentEvents(int $id,bool $productionOnly=false): array
    {
        $entities=$productionOnly?['complemento_ajuste']:['solicitacao_ajuste','complemento_ajuste'];
        return $this->rows('SELECT id,data_hora_utc,usuario_id,acao,valores_anteriores,valores_posteriores FROM auditoria WHERE entidade IN('.implode(',',array_fill(0,count($entities),'?')).') AND entidade_id=? ORDER BY data_hora_utc ASC,id ASC',array_merge($entities,[(string)$id]));
    }
}
