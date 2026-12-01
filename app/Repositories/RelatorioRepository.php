<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

/** Consultas limitadas, sem mutação de domínio; todos os filtros são parametrizados. */
final class RelatorioRepository
{
    public function __construct(private PDO $pdo){}
    public function rows(string $sql,array $args=[]): array {$q=$this->pdo->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);}
    public function options(bool $users,bool $lots,bool $categories,array $limits): array
    {
        $items=(int)$limits['max_insumos']+1;$options=(int)$limits['max_opcoes']+1;
        return ['categories'=>$categories?$this->rows('SELECT id,nome FROM categoria ORDER BY nome,id LIMIT '.$items):[],
            'items'=>$this->rows('SELECT id,codigo,nome FROM insumo ORDER BY codigo,id LIMIT '.$items),
            'users'=>$users?$this->rows('SELECT id,nome FROM usuario ORDER BY nome,id LIMIT '.$options):[],
            'lots'=>$lots?$this->rows('SELECT id,identificacao FROM lote_producao ORDER BY id DESC LIMIT '.$options):[]];
    }
    public function page(string $sql,array $args,string $order,string $direction,int $page,int $size,bool $all,int $limit): array
    {
        if(!preg_match('/\A[a-z_]+\z/',$order)||!in_array($direction,['ASC','DESC'],true))throw new \LogicException('Ordenação fora da lista.');
        $total=(int)$this->rows('SELECT COUNT(*) n FROM ('.$sql.') q',$args)[0]['n'];
        if($all&&$total>$limit)throw new \InvalidArgumentException('O resultado ultrapassa o limite de exportação. Restrinja os filtros; nenhum arquivo parcial será gerado.');
        $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);
        $rows=$this->rows('SELECT * FROM ('.$sql.') q ORDER BY '.$order.' '.$direction.',id '.$direction.' LIMIT '.($all?$limit:$size).' OFFSET '.($all?0:($page-1)*$size),$args);
        return compact('rows','total','pages','page');
    }
    public function stock(array $f): array
    {
        $a=[$f['fim_utc']];$w=[];
        foreach(['categoria_id','insumo_id','ativo'] as $key)if($f[$key]!==null){$w[]=($key==='insumo_id'?'i.id':'i.'.$key).'=?';$a[]=$f[$key];}
        $sql="SELECT i.id,i.codigo,i.nome,i.categoria_id,i.ativo,i.criado_em,c.nome categoria,u.sigla,u.casas_decimais,CAST(COALESCE(b.saldo,0) AS CHAR) saldo,b.primeiro_movimento FROM insumo i JOIN categoria c ON c.id=i.categoria_id JOIN unidade_medida u ON u.id=i.unidade_medida_id LEFT JOIN (SELECT insumo_id,SUM(sinal*quantidade) saldo,MIN(data_hora_ocorrencia) primeiro_movimento FROM movimentacao WHERE situacao IN ('CONFIRMADA','ESTORNADA') AND data_hora_ocorrencia<? GROUP BY insumo_id) b ON b.insumo_id=i.id".($w?' WHERE '.implode(' AND ',$w):'');
        return [$sql,$a];
    }
    public function movements(array $f,bool $money): array
    {
        $w=['m.data_hora_ocorrencia>=?','m.data_hora_ocorrencia<?'];$a=[$f['inicio_utc'],$f['fim_utc']];
        foreach(['insumo_id'=>'m.insumo_id','categoria_id'=>'i.categoria_id','usuario_id'=>'m.usuario_id','tipo'=>'t.codigo','origem'=>'m.origem_registro','situacao'=>'m.situacao'] as $key=>$field)if($f[$key]!==null&&$f[$key]!==''){$w[]=$field.'=?';$a[]=$f[$key];}
        return ["SELECT m.id,i.id insumo_id,i.codigo,i.nome,c.nome categoria,u.sigla,u.casas_decimais,t.codigo tipo,m.tipo_movimentacao_id,m.motivo_movimentacao_id,mm.nome motivo,m.quantidade,m.sinal,m.data_hora_ocorrencia,m.data_hora_registro,m.usuario_id,us.nome responsavel,m.justificativa,m.documento_referencia,m.fornecedor,m.origem_registro,m.eh_estorno,m.movimentacao_referencia_id,m.situacao,m.saldo_anterior,m.saldo_posterior,m.importacao_id,m.calculo_consumo_id,m.solicitacao_ajuste_id".($money?',m.custo_unitario':'')." FROM movimentacao m JOIN insumo i ON i.id=m.insumo_id JOIN categoria c ON c.id=i.categoria_id JOIN unidade_medida u ON u.id=i.unidade_medida_id JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id JOIN usuario us ON us.id=m.usuario_id LEFT JOIN motivo_movimentacao mm ON mm.id=m.motivo_movimentacao_id WHERE ".implode(' AND ',$w),$a];
    }
    public function inventory(array $f,bool $money,bool $canClose): array
    {
        $w=['v.data_hora_corte>=?','v.data_hora_corte<?'];$a=[$f['inicio_utc'],$f['fim_utc']];
        foreach(['inventario_id'=>'v.id','insumo_id'=>'it.insumo_id','categoria_id'=>'it.categoria_id_corte','tipo_inventario'=>'v.tipo','situacao'=>'v.situacao','tolerancia'=>'d.classificacao_tolerancia','tratamento'=>'d.situacao_tratamento'] as $key=>$field)if($f[$key]!==null&&$f[$key]!==''){$w[]=$field.'=?';$a[]=$f[$key];}
        $from=' FROM inventario_item it JOIN inventario v ON v.id=it.inventario_id';
        $base='v.id inventario_id,v.tipo tipo_inventario,v.situacao,v.data_hora_corte,it.insumo_id,it.codigo_corte codigo,it.nome_corte nome,it.unidade_sigla_corte sigla,it.casas_decimais_corte casas_decimais';
        // Somente encerrados liberam os dados comparativos para quem não pode encerrar.
        $visible=$canClose?'1=1':"v.situacao NOT IN ('ABERTO','EM_CONTAGEM')";
        if($f['detalhe']==='CONTAGENS'){
            $sql='SELECT cf.id,'.$base.',cf.versao,cf.quantidade,cf.contador_id usuario_id,us.nome responsavel,cf.data_hora_contagem,cf.observacao,cf.importacao_id'.$from.' JOIN contagem_fisica cf ON cf.inventario_item_id=it.id JOIN usuario us ON us.id=cf.contador_id';
        }elseif($f['detalhe']==='AJUSTES'){
            $sql='SELECT aj.id,'.$base.',aj.quantidade_solicitada,aj.quantidade_aprovada,aj.situacao situacao_ajuste,aj.solicitante_id usuario_id,aj.data_hora_solicitacao,aj.aprovador_id,aj.data_hora_decisao,aj.motivo,aj.motivo_decisao'.$from.' JOIN divergencia d ON d.inventario_item_id=it.id JOIN solicitacao_ajuste aj ON aj.divergencia_id=d.id';
            $w[]=$visible;
        }else{
            $sql='SELECT it.id,'.$base.',d.id divergencia_id,d.contagem_referencia_id,cf.versao,cf.quantidade quantidade_fisica,CASE WHEN '.$visible.' THEN it.saldo_virtual_corte ELSE NULL END saldo_virtual_corte,CASE WHEN '.$visible.' THEN d.diferenca_quantidade ELSE NULL END diferenca_quantidade,CASE WHEN '.$visible.' THEN d.percentual_divergencia ELSE NULL END percentual_divergencia,d.classificacao_tolerancia,d.situacao_tratamento,ca.nome causa,(SELECT COUNT(*) FROM solicitacao_ajuste aj WHERE aj.divergencia_id=d.id) ajustes';
            if($money)$sql.=',CASE WHEN '.$visible.' THEN d.valor_divergencia ELSE NULL END valor_divergencia';
            $sql.=$from.' LEFT JOIN divergencia d ON d.inventario_item_id=it.id LEFT JOIN contagem_fisica cf ON cf.id=d.contagem_referencia_id LEFT JOIN causa_divergencia ca ON ca.id=d.causa_divergencia_id';
        }
        return [$sql.' WHERE '.implode(' AND ',$w),$a];
    }
    public function divergences(array $f,bool $money): array
    {
        $f['detalhe']='ITENS';[$sql,$a]=$this->inventory($f,$money,true);
        return [$sql.' AND d.id IS NOT NULL',$a];
    }
    public function history(array $f,bool $money): array
    {
        $a=[$f['inicio_utc'],$f['fim_utc']];$w=['data_utc>=?','data_utc<?'];
        if($f['usuario_id']!==null){$w[]='usuario_id=?';$a[]=$f['usuario_id'];}
        if($f['insumo_id']!==null){$w[]='insumo_id=?';$a[]=$f['insumo_id'];}
        if($f['entidade']==='IMPORTACOES'){
            $sql="SELECT f.id,'Importação' entidade,NULL insumo_id,f.tipo referencia,f.situacao,f.total_lidas,f.total_aceitas,f.total_rejeitadas,f.usuario_id,us.nome responsavel,f.data_hora data_utc FROM importacao f JOIN usuario us ON us.id=f.usuario_id";
            // Um arquivo pode conter muitos insumos: filtrar por EXISTS sem multiplicar linhas.
            if($f['insumo_id']!==null){array_pop($w);array_pop($a);$w[]='(EXISTS(SELECT 1 FROM movimentacao m WHERE m.importacao_id=q.id AND m.insumo_id=?) OR EXISTS(SELECT 1 FROM contagem_fisica cf JOIN inventario_item it ON it.id=cf.inventario_item_id WHERE cf.importacao_id=q.id AND it.insumo_id=?) OR EXISTS(SELECT 1 FROM consumo_efetivo ce WHERE ce.importacao_id=q.id AND ce.insumo_id=?))';$a=array_merge($a,[$f['insumo_id'],$f['insumo_id'],$f['insumo_id']]);}
        }elseif($f['entidade']==='AJUSTES'){
            $sql="SELECT aj.id,'Ajuste' entidade,aj.insumo_id,aj.codigo_insumo_solicitado referencia,aj.situacao,aj.quantidade_solicitada,aj.quantidade_aprovada,aj.unidade_sigla_solicitada sigla,aj.casas_decimais_solicitadas casas_decimais,aj.divergencia_id,aj.solicitante_id usuario_id,us.nome responsavel,aj.data_hora_solicitacao data_utc,aj.aprovador_id,aj.data_hora_decisao,aj.motivo,aj.motivo_decisao FROM solicitacao_ajuste aj JOIN insumo i ON i.id=aj.insumo_id JOIN unidade_medida u ON u.id=i.unidade_medida_id JOIN usuario us ON us.id=aj.solicitante_id";
        }else{
            $a[0]=$f['data_inicio'];$a[1]=(new \DateTimeImmutable($f['data_fim']))->modify('+1 day')->format('Y-m-d');
            $sql="SELECT CONCAT('C',p.id) id,'Consumo' entidade,p.insumo_id,i.codigo referencia,p.vigencia_inicio,p.vigencia_fim,p.fator,p.unidade_fator,p.criado_por_id usuario_id,us.nome responsavel,p.vigencia_inicio data_utc,p.motivo_alteracao motivo FROM parametro_consumo p JOIN insumo i ON i.id=p.insumo_id JOIN usuario us ON us.id=p.criado_por_id";
            $sql.=" UNION ALL SELECT CONCAT('R',p.id),'Reposição',p.insumo_id,i.codigo,p.vigencia_inicio,p.vigencia_fim,NULL,CONCAT('Mínimo ',COALESCE(p.estoque_minimo,'?'),'; janela ',COALESCE(p.janela_analise_dias,'?'),'; prazo ',COALESCE(p.prazo_reposicao_dias,'?'),'; segurança ',COALESCE(p.dias_seguranca,'?')),p.usuario_id,us.nome,p.vigencia_inicio,'Horário de criação não disponível; referência pela vigência' FROM insumo_parametro_reposicao p JOIN insumo i ON i.id=p.insumo_id JOIN usuario us ON us.id=p.usuario_id";
            if($money)$sql.=" UNION ALL SELECT CONCAT('V',p.id),'Custo',p.insumo_id,i.codigo,p.vigencia_inicio,p.vigencia_fim,p.custo_unitario,'BRL/unidade',p.usuario_id,us.nome,p.vigencia_inicio,'Horário de criação não disponível; referência pela vigência' FROM insumo_custo p JOIN insumo i ON i.id=p.insumo_id JOIN usuario us ON us.id=p.usuario_id";
        }
        return ['SELECT * FROM ('.$sql.') q WHERE '.implode(' AND ',$w),$a];
    }
}
