<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{RelatorioRepository,CargoPermissaoRepository,IndicadorRepository};
use PDO;

final class RelatorioService extends ServicoM2
{
    private array $limits;
    private RelatorioRepository $repo;
    public function __construct(PDO $pdo,array $policy,?array $limits=null)
    {
        parent::__construct($pdo,$policy);$this->repo=new RelatorioRepository($pdo);
        $this->limits=$limits??require dirname(__DIR__,2).'/config/relatorios.php';
    }
    public function form(int $actor): array
    {
        $p=(new CargoPermissaoRepository($this->pdo))->forUser($actor);$catalog=[];
        foreach(RelatorioCatalogo::all() as $key=>$r)if(RelatorioCatalogo::allowed($p,$key))$catalog[$key]=$r;
        if(!$catalog)throw new \DomainException('Seu perfil não possui acesso aos relatórios.');
        $options=$this->repo->options(isset($catalog['MOVIMENTACOES'])||isset($catalog['HISTORICO']),isset($catalog['CONSUMO']),array_keys($catalog)!==['CONSUMO'],$this->limits);
        if(($p['consultar_historico_movimentacoes']??null)==='PROPRIAS')$options['users']=array_values(array_filter($options['users'],static fn($u)=>(int)$u['id']===$actor));
        foreach(['items'=>$this->limits['max_insumos'],'users'=>$this->limits['max_opcoes'],'lots'=>$this->limits['max_opcoes'],'categories'=>$this->limits['max_insumos']] as $key=>$max)if(count($options[$key])>$max)throw new \InvalidArgumentException('Há muitas opções para carregar. Solicite um recorte do catálogo ao responsável.');
        return $options+['catalog'=>$catalog,'entities'=>RelatorioCatalogo::entities($p),'limits'=>$this->limits];
    }
    private function filters(string $type,array $in): array
    {
        DadosInsumo::fields($in,array_merge(RelatorioCatalogo::filters($type),['pagina','ordem','direcao']));
        $f=array_fill_keys(['categoria_id','insumo_id','usuario_id','lote_producao_id','inventario_id','ativo'],null);
        foreach($f as $key=>$v)if(($in[$key]??'')!=='')$f[$key]=DadosInsumo::integer($in[$key],$key==='ativo'?0:1,$key==='ativo'?1:4294967295);
        $today=DadosConsumo::today();$f['data_inicio']=DadosConsumo::date($in['data_inicio']??(new \DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d'));
        $f['data_fim']=DadosConsumo::date($in['data_fim']??$today);
        if(in_array($type,['ESTOQUE','CRITICO'],true))$f['data_inicio']=$f['data_fim'];
        if($f['data_inicio']>$f['data_fim']||$f['data_fim']>$today)throw new \InvalidArgumentException('Confira o período: início anterior ao fim e sem datas futuras.');
        if((int)(new \DateTimeImmutable($f['data_inicio']))->diff(new \DateTimeImmutable($f['data_fim']))->days>=$this->limits['max_dias'])throw new \InvalidArgumentException('Restrinja o período a até '.$this->limits['max_dias'].' dias.');
        $zone=new \DateTimeZone('America/Sao_Paulo');$f['inicio_utc']=(new \DateTimeImmutable($f['data_inicio'],$zone))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $f['fim_utc']=(new \DateTimeImmutable($f['data_fim'],$zone))->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        if($f['data_fim']===$today)$f['fim_utc']=gmdate('Y-m-d H:i:s',time()+1);
        $choices=['tipo'=>['ENTRADA','SAIDA','PERDA','DEVOLUCAO','AJUSTE','CONSUMO'],'origem'=>['MANUAL','IMPORTACAO','CALCULO','AJUSTE'],'nivel'=>['NORMAL','REPOSICAO','CRITICO','ZERADO','INDEFINIDO'],'tipo_inventario'=>['QUINZENAL','EXTRAORDINARIO'],'tolerancia'=>['SEM_DIVERGENCIA','DENTRO','FORA','NAO_CONTADO'],'tratamento'=>['EM_TRATAMENTO','TRATADA','PENDENTE'],'situacao'=>$type==='INVENTARIOS'?['ABERTO','EM_CONTAGEM','ENCERRADO','CANCELADO']:['CONFIRMADA','ESTORNADA'],'detalhe'=>['ITENS','CONTAGENS','AJUSTES'],'fonte'=>['INFORMADO_DIRETO','APURADO_INVENTARIO'],'entidade'=>['MOVIMENTACOES','PARAMETROS','AJUSTES','IMPORTACOES']];
        foreach($choices as $key=>$allowed){$value=$in[$key]??($key==='detalhe'?'ITENS':'');if(!is_string($value)||($value!==''&&!in_array($value,$allowed,true)))throw new \InvalidArgumentException('Filtro inválido: '.$key.'.');$f[$key]=$value;}
        if($type==='CONSUMO'&&($f['insumo_id']===null||$f['fonte']===''))throw new \InvalidArgumentException('Selecione o insumo e a fonte do consumo efetivo.');
        if($type==='HISTORICO'&&$f['entidade']==='')throw new \InvalidArgumentException('Selecione a entidade do histórico operacional.');
        if($type==='CRITICO'&&$f['nivel']!==''&&!in_array($f['nivel'],['REPOSICAO','CRITICO','ZERADO'],true))throw new \InvalidArgumentException('Selecione um nível de atenção do estoque.');
        $f['pagina']=DadosInsumo::integer($in['pagina']??'1',1,1000000);$f['ordem']=$in['ordem']??'id';$f['direcao']=$in['direcao']??'DESC';
        if(!is_string($f['ordem'])||!preg_match('/\A[a-z_]+\z/',$f['ordem'])||!in_array($f['direcao'],['ASC','DESC'],true))throw new \InvalidArgumentException('Ordenação inválida.');return $f;
    }
    public static function rightsHash(array $p): string {ksort($p);return hash('sha256',json_encode($p,JSON_THROW_ON_ERROR));}
    public function emit(int $actor,string $type,array $input,string $mode='TELA',string $format='CSV'): array
    {
        if(!in_array($mode,['TELA','EXPORTACAO'],true))throw new \InvalidArgumentException('Emissão inválida.');
        return $this->atomic($actor,'visualizar_relatorios',function(array $p)use($actor,$type,$input,$mode,$format):array{
            if(!RelatorioCatalogo::allowed($p,$type))throw new \DomainException('Seu acesso não permite este relatório.');
            $canExport=AutorizacaoService::allows($p,'exportar_dados',$type==='CONSUMO'?'CONSUMO':null);
            if($mode==='EXPORTACAO'&&!$canExport)throw new \DomainException('Exportação não autorizada.');
            $f=$this->filters($type,$input);$money=AutorizacaoService::allows($p,'visualizar_valores_monetarios');$all=$mode==='EXPORTACAO';
            if(($type==='MOVIMENTACOES'||($type==='HISTORICO'&&$f['entidade']==='MOVIMENTACOES'))&&($p['consultar_historico_movimentacoes']??null)==='PROPRIAS')$f['usuario_id']=$actor;
            $result=LoteImportacao::read($this->pdo,function()use($actor,$type,$f,$money,$all,$p):array{
                if(in_array($type,['ESTOQUE','CRITICO','CUSTOS'],true))return $this->stock($type,$f,$money,$all);
                $summary=[];$warning=null;
                if($type==='MOVIMENTACOES'||($type==='HISTORICO'&&$f['entidade']==='MOVIMENTACOES')){if($type==='HISTORICO'&&!isset(RelatorioCatalogo::entities($p)['MOVIMENTACOES']))throw new \DomainException('Entidade não autorizada.');$mf=$f;if(($p['consultar_historico_movimentacoes']??null)==='PROPRIAS')$mf['usuario_id']=$actor;[$sql,$args]=$this->repo->movements($mf,$money);}
                elseif($type==='INVENTARIOS')[$sql,$args]=$this->repo->inventory($f,$money,AutorizacaoService::allows($p,'encerrar_inventario'));
                elseif($type==='DIVERGENCIAS')[$sql,$args]=$this->repo->divergences($f,$money);
                elseif($type==='CONSUMO')[$sql,$args,$summary,$warning]=$this->consumption($actor,$f);
                else{if(!isset(RelatorioCatalogo::entities($p)[$f['entidade']]))throw new \DomainException('Entidade do histórico não autorizada.');[$sql,$args]=$this->repo->history($f,$money);}
                $sample=$this->repo->rows('SELECT * FROM ('.$sql.') q LIMIT 1',$args);$columns=RelatorioApresentacao::columns($sample[0]??['id'=>null,'codigo'=>null,'nome'=>null],$money);
                if(!isset($columns[$f['ordem']]))throw new \InvalidArgumentException('Campo de ordenação indisponível neste relatório.');
                $page=$this->repo->page($sql,$args,$f['ordem'],$f['direcao'],$f['pagina'],$this->limits['por_pagina'],$all,$this->limits['max_exportacao']);
                if(isset($columns['quantidade'],$columns['sinal'],$columns['tipo'],$columns['sigla']))foreach($this->repo->rows('SELECT tipo,sigla,CAST(SUM(CAST(quantidade AS DECIMAL(32,4))*sinal) AS CHAR) total FROM ('.$sql.') q GROUP BY tipo,sigla',$args) as $total)$summary['Impacto líquido · '.RelatorioApresentacao::cell('tipo',$total['tipo'])][$total['sigla']]=DecimalEstoque::format(DecimalEstoque::scaled((string)$total['total']));
                if($type==='DIVERGENCIAS')foreach($this->repo->rows('SELECT sigla,CASE WHEN COUNT(diferenca_quantidade)=COUNT(*) THEN CAST(SUM(CAST(diferenca_quantidade AS DECIMAL(32,4))) AS CHAR) ELSE NULL END total FROM ('.$sql.') q GROUP BY sigla',$args) as $total)$summary['Diferença registrada'][$total['sigla']]=$total['total']===null?null:DecimalEstoque::format(DecimalEstoque::scaled((string)$total['total']));
                return $page+['columns'=>$columns,'summary'=>$summary,'warning'=>$warning,'source'=>'Registros de domínio M3–M6; versões e referências originais preservadas.'];
            });
            $now=gmdate('Y-m-d H:i:s');$filtered=array_intersect_key($f,array_flip(array_merge(RelatorioCatalogo::filters($type),['ordem','direcao'])));
            $result+=['type'=>$type,'title'=>RelatorioCatalogo::all()[$type][0],'filters'=>$filtered,'emitted'=>$now,'money'=>$money,'actor'=>$actor,'rights'=>self::rightsHash($p),'canExport'=>$canExport];
            foreach($result['rows'] as &$row){$row['href']=null;
                if(in_array($type,['ESTOQUE','CRITICO','CUSTOS'],true))$row['href']='/insumos/detalhes?id='.(int)$row['id'];
                elseif($type==='MOVIMENTACOES'||($type==='HISTORICO'&&$f['entidade']==='MOVIMENTACOES'))$row['href']='/movimentacoes/historico/detalhes?id='.(int)$row['id'];
                elseif($type==='INVENTARIOS')$row['href']='/inventarios/detalhes?id='.(int)$row['inventario_id'];
                elseif($type==='DIVERGENCIAS')$row['href']='/inventarios/divergencias/detalhes?id='.(int)$row['divergencia_id'];
                elseif($type==='CONSUMO'&&$row['producao_id']!==null)$row['href']='/consumo/producao?id='.(int)$row['producao_id'];
                elseif($type==='HISTORICO'&&$f['entidade']==='IMPORTACOES')$row['href']='/arquivos/detalhes?id='.(int)$row['id'];
                elseif($type==='HISTORICO'&&$f['entidade']==='AJUSTES')$row['href']='/ajustes/detalhes?id='.(int)$row['id'];
                elseif($type==='HISTORICO'&&$f['entidade']==='PARAMETROS'&&$row['entidade']==='Consumo')$row['href']='/consumo/parametros/historico?id='.(int)$row['insumo_id'];
            }unset($row);
            if($mode==='EXPORTACAO')$result['bytes']=$this->spreadsheet($result,$format);
            $this->audit->domainChanged($actor,0,$all?'RELATORIO_EXPORTADO':'RELATORIO_EMITIDO','relatorio',null,['tipo'=>$type,'filtros'=>$filtered,'registros'=>$result['total'],'pagina'=>$result['page'],'linhas_entregues'=>count($result['rows']),'formato'=>$all?$format:'HTML'],$now);return $result;
        },$type==='CONSUMO'?'CONSUMO':null);
    }
    public function printSnapshot(int $actor,array $snapshot): array
    {
        return $this->atomic($actor,'visualizar_relatorios',function(array $p)use($actor,$snapshot):array{
            if(($snapshot['actor']??null)!==$actor||!isset($snapshot['type'],$snapshot['rights'],$snapshot['emitted'])||!RelatorioCatalogo::allowed($p,$snapshot['type'])||!hash_equals(self::rightsHash($p),$snapshot['rights'])||strtotime($snapshot['emitted'].' UTC')<time()-$this->limits['validade_segundos'])throw new \DomainException('O relatório expirou ou seu acesso mudou. Gere novamente antes de imprimir.');
            $this->audit->domainChanged($actor,0,'RELATORIO_IMPRESSAO','relatorio',null,['tipo'=>$snapshot['type'],'filtros'=>$snapshot['filters'],'pagina'=>$snapshot['page'],'linhas'=>count($snapshot['rows']),'emissao_original'=>$snapshot['emitted']],gmdate('Y-m-d H:i:s'));return $snapshot;
        },($snapshot['type']??'')==='CONSUMO'?'CONSUMO':null);
    }
    private function spreadsheet(array $r,string $format): string
    {
        $rows=[array_values($r['columns'])];foreach($r['rows'] as $row){$line=[];foreach($r['columns'] as $key=>$label)$line[]=RelatorioApresentacao::cell($key,$row[$key]??null,$row);$rows[]=$line;}
        $info=[['COGRAN',$r['title']],['Emissão em Brasília',RelatorioApresentacao::cell('data_utc',$r['emitted'])],['Filtros',json_encode($r['filters'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)],['Escopo','Todas as linhas filtradas; emissão independente da consulta anterior'],['Fonte',$r['source']]];
        foreach($r['summary'] as $name=>$values)foreach($values as $unit=>$value)$info[]=[$name,$value===null?'Não disponível':$value,$unit];
        $size=0;foreach(array_merge($rows,$info) as $line)foreach($line as $v)$size+=strlen((string)$v)+8;
        if($size>$this->limits['max_bytes'])throw new \InvalidArgumentException('Resultado acima do limite de memória. Restrinja os filtros.');
        $sheets=$format==='CSV'?['Dados'=>array_merge($info,[[]],$rows)]:['Dados'=>$rows,'Informacoes'=>$info];
        $bytes=(new PlanilhaService(require dirname(__DIR__,2).'/config/importacoes.php'))->write($format,$sheets);
        if(strlen($bytes)>$this->limits['max_bytes'])throw new \InvalidArgumentException('Arquivo acima do limite. Restrinja os filtros.');return $bytes;
    }
    // Métodos de domínio abaixo reutilizam as regras versionadas existentes.
    private function stock(string $type,array $f,bool $money,bool $all): array
    {
        [$sql,$args]=$this->repo->stock($f);$rows=$this->repo->rows($sql.' ORDER BY i.id LIMIT '.($this->limits['max_insumos']+1),$args);
        if(count($rows)>$this->limits['max_insumos'])throw new \InvalidArgumentException('Há muitos insumos para analisar a situação. Restrinja categoria ou insumo.');
        // Evita carregar uma janela operacional sem limite antes do enrich existente.
        $at=(new \DateTimeImmutable($f['fim_utc'],new \DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s');
        if($rows){$ids=array_column($rows,'id');$n=$this->repo->rows('SELECT COUNT(*) n FROM movimentacao WHERE insumo_id IN('.implode(',',array_fill(0,count($ids),'?')).') AND data_hora_ocorrencia<?',$ids?array_merge($ids,[$f['fim_utc']]):[])[0]['n'];if((int)$n>$this->limits['max_movimentos'])throw new \InvalidArgumentException('Muitos movimentos para analisar os parâmetros. Restrinja o insumo.');}
        $enriched=(new InsumoConsultaService($this->pdo,$this->policy))->enrich($rows,$money,$at,[],$f['data_fim']);$selected=[];
        foreach($enriched as $id=>$r){$r['saldo']=DecimalEstoque::format(DecimalEstoque::scaled((string)$r['saldo']));$level=$r['situacao']['nivel'];if($f['nivel']!==''&&$level!==$f['nivel'])continue;if($type==='CRITICO'&&!in_array($level,['REPOSICAO','CRITICO','ZERADO'],true))continue;
            $projection=ProjecaoEstoque::calculate($r['saldo'],$r['consumo_liquido'],$r['parametros']['janela_analise_dias'],$r['parametros']['prazo_reposicao_dias'],$r['parametros']['dias_seguranca'],$f['data_fim']);
            $selected[$id]=array_intersect_key($r,array_flip(['id','codigo','nome','categoria','saldo','sigla','casas_decimais','ativo','custo_unitario']))+['nivel'=>$level,'cmd'=>$r['situacao']['cmd']['value']??null,'cobertura'=>$projection['cobertura']]+$r['parametros'];
            if($money)$selected[$id]['valor_estoque']=$r['valor_estoque']['value']??null;
        }
        if($type==='CUSTOS')$selected=$this->costs($selected,$enriched,$f);
        $columns=RelatorioApresentacao::columns($selected?reset($selected):['id'=>null,'codigo'=>null,'nome'=>null,'categoria'=>null,'saldo'=>null,'sigla'=>null,'nivel'=>null],$money);
        $orders=['id'=>'i.id','codigo'=>'i.codigo','nome'=>'i.nome','categoria'=>'c.nome','ativo'=>'i.ativo'];
        if(!isset($orders[$f['ordem']]))throw new \InvalidArgumentException('Ordene este relatório por registro, código, nome ou categoria.');
        $ids=array_keys($selected);$where=$ids?'i.id IN ('.implode(',',array_fill(0,count($ids),'?')).')':'1=0';
        $total=count($ids);if($all&&$total>$this->limits['max_exportacao'])throw new \InvalidArgumentException('Restrinja os filtros antes de exportar.');
        $pages=max(1,(int)ceil($total/$this->limits['por_pagina']));$page=min($f['pagina'],$pages);
        $pageIds=$this->repo->rows('SELECT i.id FROM insumo i JOIN categoria c ON c.id=i.categoria_id WHERE '.$where.' ORDER BY '.$orders[$f['ordem']].' '.$f['direcao'].',i.id '.$f['direcao'].' LIMIT '.($all?$this->limits['max_exportacao']:$this->limits['por_pagina']).' OFFSET '.($all?0:($page-1)*$this->limits['por_pagina']),$ids);
        $out=[];foreach($pageIds as $r)$out[]=$selected[$r['id']];
        $totals=[];foreach($selected as $r){$unit=$r['sigla'];$totals[$unit]=DecimalEstoque::add($totals[$unit]??'0',DecimalEstoque::scaled($r['saldo']));}foreach($totals as &$n)$n=DecimalEstoque::format($n);unset($n);
        $summary=['Saldo por unidade'=>$totals];if($money){foreach(['valor_estoque','custo_consumo','perdas_valoradas'] as $key){$sum='0';$missing=false;$has=false;foreach($selected as $r)if(array_key_exists($key,$r)){$has=true;if($r[$key]===null)$missing=true;else $sum=DecimalEstoque::add($sum,DecimalEstoque::scaled($r[$key]));}if($has)$summary[RelatorioApresentacao::columns([$key=>null],true)[$key]]=['BRL'=>$missing?null:DecimalEstoque::format($sum)];}}
        return ['rows'=>$out,'columns'=>$columns,'total'=>$total,'pages'=>$pages,'page'=>$page,'summary'=>$summary,'source'=>'Livro M3; custos e parâmetros vigentes na data-base; situação RF015. Cadastro e categorias atuais.'];
    }
    private function costs(array $selected,array $enriched,array $f): array
    {
        $ids=array_keys($selected);if(!$ids)return [];$mov=(new IndicadorRepository($this->pdo))->movements($f['inicio_utc'],$f['fim_utc'],$ids);
        if(count($mov)>$this->limits['max_movimentos'])throw new \InvalidArgumentException('Muitos movimentos para valorar. Restrinja período ou insumo.');
        $totals=$seen=$missing=[];
        foreach($mov as $m){$key=IndicadorService::isConsumption($m)?'custo_consumo':($m['tipo']==='PERDA'?'perdas_valoradas':null);if($key===null)continue;
            $id=$m['insumo_id'];$seen[$id][$key]=true;$day=(new \DateTimeImmutable($m['data_hora_ocorrencia'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');
            // Mesmo contrato M7: custo vigente na data civil de cada lançamento.
            $cost=InsumoConsultaService::vigente($enriched[$id]['historico_custos']??[],$day);
            if($cost===null){$missing[$id][$key]=true;continue;}
            $amount=DecimalEstoque::mul(DecimalEstoque::mul(DecimalEstoque::scaled((string)$m['quantidade']),(string)(-(int)$m['sinal'])),DecimalEstoque::scaled((string)$cost['custo_unitario']));
            $totals[$id][$key]=DecimalEstoque::add($totals[$id][$key]??'0',$amount);
        }
        foreach($selected as $id=>&$r){foreach(['custo_consumo','perdas_valoradas'] as $key)$r[$key]=isset($seen[$id][$key])&&!isset($missing[$id][$key])?DecimalEstoque::ratio($totals[$id][$key]??'0',10000)['value']:null;unset($r['nivel'],$r['cmd'],$r['cobertura'],$r['estoque_minimo'],$r['prazo_reposicao_dias'],$r['dias_seguranca'],$r['janela_analise_dias']);}unset($r);return $selected;
    }
    private function consumption(int $actor,array $f): array
    {
        $filters=['insumo_id'=>(string)$f['insumo_id'],'fonte'=>$f['fonte'],'data_inicio'=>$f['data_inicio'],'data_fim'=>$f['data_fim']];if($f['lote_producao_id']!==null)$filters['lote_producao_id']=(string)$f['lote_producao_id'];
        (new \Cogran\Repositories\ExportacaoRepository($this->pdo))->bound('CONSUMO',$filters,$this->limits['max_exportacao']);$d=(new ConsumoService($this->pdo,$this->policy))->compare($actor,$filters);
        $calculations=array_column($d['calculations'],'id');$effectives=array_column($d['effectiveRows'],'id');
        $where=$calculations?'c.id IN('.implode(',',array_fill(0,count($calculations),'?')).')':'1=0';$args=$calculations;
        $sql="SELECT CONCAT('C',c.id) id,'Estimado' tipo_registro,c.insumo_id,i.codigo,i.nome,u.sigla,u.casas_decimais,c.resultado quantidade,r.id producao_id,l.identificacao lote,c.parametro_consumo_id parametro_id,r.data_processamento,NULL fonte,NULL periodo_inicio,NULL periodo_fim,r.versao versao_producao,c.versao versao_calculo,mc.codigo modelo,pc.fator,pc.unidade_fator,r.quantidade_aves,r.peso_medio,r.peso_total,r.base_peso FROM calculo_consumo c JOIN parametro_consumo pc ON pc.id=c.parametro_consumo_id JOIN modelo_consumo mc ON mc.id=pc.modelo_consumo_id JOIN registro_producao r ON r.id=c.registro_producao_id JOIN lote_producao l ON l.id=r.lote_producao_id JOIN insumo i ON i.id=c.insumo_id JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE ".$where;
        $where=$effectives?'e.id IN('.implode(',',array_fill(0,count($effectives),'?')).')':'1=0';$args=array_merge($args,$effectives);
        $sql.=" UNION ALL SELECT CONCAT('E',e.id),'Efetivo',e.insumo_id,i.codigo,i.nome,u.sigla,u.casas_decimais,e.quantidade,NULL,l.identificacao,NULL,NULL,e.fonte,e.periodo_inicio,e.periodo_fim,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL FROM consumo_efetivo e JOIN insumo i ON i.id=e.insumo_id JOIN unidade_medida u ON u.id=i.unidade_medida_id LEFT JOIN lote_producao l ON l.id=e.lote_producao_id WHERE ".$where;
        return [$sql,$args,['Estimado'=>[$d['item']['sigla']=>$d['estimated']],'Efetivo'=>[$d['item']['sigla']=>$d['effective']],'Desvio'=>[$d['item']['sigla']=>$d['delta']],'Desvio percentual'=>['%'=>$d['percent']]],$d['warning']];
    }
}
