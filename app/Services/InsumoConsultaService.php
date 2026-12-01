<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\InsumoConsultaRepository;
use InvalidArgumentException;

final class InsumoConsultaService extends ServicoM2
{
    public static function vigente(array $rows,string $date): ?array
    {
        $found=array_values(array_filter($rows,static fn($r)=>$r['vigencia_inicio']<=$date&&($r['vigencia_fim']===null||$r['vigencia_fim']>=$date)));
        return count($found)===1?$found[0]:null;
    }
    private function filters(array $input): array
    {
        $f=['codigo'=>DadosInsumo::text($input,'codigo',30),'nome'=>DadosInsumo::text($input,'nome',150),'categoria_id'=>null,'ativo'=>null,'pagina'=>DadosInsumo::integer($input['pagina']??'1',1,1000000),'ordenar'=>$input['ordenar']??'nome','direcao'=>$input['direcao']??'ASC','nivel'=>$input['nivel']??''];
        if(($input['categoria_id']??'')!=='')$f['categoria_id']=DadosInsumo::integer($input['categoria_id'],1,4294967295);
        if(($input['ativo']??'')!=='')$f['ativo']=DadosInsumo::integer($input['ativo'],0,1);
        if(!in_array($f['ordenar'],['codigo','nome','categoria','ativo','criado_em'],true)||!in_array($f['direcao'],['ASC','DESC'],true)||!in_array($f['nivel'],['','NORMAL','REPOSICAO','CRITICO','ZERADO','INDEFINIDO'],true))throw new InvalidArgumentException('Filtros ou ordenação inválidos.');
        return $f;
    }
    /** Lotes constantes de consultas; nenhum SELECT de custo para perfis sem direito monetário. */
    public function enrich(array $rows,bool $money,string $now,array $overrides=[],?string $effectiveDate=null): array
    {
        if(!$rows)return [];$repo=new InsumoConsultaRepository($this->pdo);$ids=array_map(static fn($r)=>(int)$r['id'],$rows);$byParam=[];$byCost=[];
        foreach($repo->versions('insumo_parametro_reposicao',$ids) as $r)$byParam[$r['insumo_id']][]=$r;
        if($money)foreach($repo->versions('insumo_custo',$ids) as $r)$byCost[$r['insumo_id']][]=$r;
        $globals=[];foreach($repo->globals($now) as $r)$globals[$r['chave']][]=$r;
        $maxWindow=1;$result=[];
        foreach($rows as $row){
            $id=$row['id'];$history=$byParam[$id]??[];$own=array_key_exists($id,$overrides)?$overrides[$id]:self::vigente($history,$effectiveDate??substr($now,0,10));$parameters=[];$sources=[];$warnings=[];
            foreach(['estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias'] as $key){
                $global=count($globals[$key]??[])===1?$globals[$key][0]:null;$value=$own[$key]??($global['valor']??null);$sources[$key]=isset($own[$key])?'insumo':($global?'global':'ausente');
                try{$parameters[$key]=$value===null?null:($key==='estoque_minimo'?DadosInsumo::storedDecimal((string)$value,(int)$row['casas_decimais']):DadosInsumo::integer((string)$value,$key==='dias_seguranca'?0:1,65535));}
                catch(InvalidArgumentException $e){$parameters[$key]=null;$warnings[]='Configuração inválida: '.$key;}
            }
            $maxWindow=max($maxWindow,$parameters['janela_analise_dias']??1);
            $row['parametros']=$parameters;$row['fontes']=$sources;$row['historico_parametros']=$history;$row['avisos_configuracao']=$warnings;
            if($money){$row['historico_custos']=$byCost[$id]??[];$cost=self::vigente($row['historico_custos'],$effectiveDate??substr($now,0,10));$row['custo_unitario']=$cost['custo_unitario']??null;
                $row['valor_estoque']=$cost===null?null:DecimalEstoque::ratio(DecimalEstoque::mul(DecimalEstoque::scaled((string)$row['saldo']),DecimalEstoque::scaled((string)$cost['custo_unitario'])),10000);
            }
            $result[$id]=$row;
        }
        $instant=new \DateTimeImmutable($now,new \DateTimeZone('UTC'));$start=$instant->modify('-'.$maxWindow.' days')->format('Y-m-d H:i:s');$consumption=$repo->consumption($ids,$start,$now);$net=[];$evidence=[];
        foreach($consumption as $m){$id=$m['insumo_id'];$window=$result[$id]['parametros']['janela_analise_dias'];if($window===null)continue;$startItem=$instant->modify('-'.$window.' days')->format('Y-m-d H:i:s');if($m['data_hora_ocorrencia']<$startItem)continue;
            $n=DecimalEstoque::mul(DecimalEstoque::scaled((string)$m['quantidade']),(string)(-(int)$m['sinal']));$net[$id]=DecimalEstoque::add($net[$id]??'0',$n);$evidence[$id]=true;
        }
        foreach($result as $id=>&$row){
            $window=$row['parametros']['janela_analise_dias'];$startItem=$window===null?null:$instant->modify('-'.$window.' days')->format('Y-m-d H:i:s');
            // Ausência de movimentos não prova consumo zero nem cobertura da janela.
            $known=isset($evidence[$id])&&$startItem!==null&&$row['primeiro_movimento']!==null&&$row['primeiro_movimento']<=$startItem;
            $row['consumo_liquido']=$known?DecimalEstoque::format($net[$id]):null;$row['janela_inicio']=$startItem;$row['janela_fim']=$now;
            $row['situacao']=SituacaoEstoqueService::evaluate((string)$row['saldo'],$row['parametros'],$row['consumo_liquido']);
        }unset($row);return $result;
    }
    public function search(int $actor,array $input): array
    {
        return $this->atomic($actor,'consultar_insumos',function(array $permissions)use($input):array{
            $f=$this->filters($input);$repo=new InsumoConsultaRepository($this->pdo);$now=gmdate('Y-m-d H:i:s');$money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$ids=null;$context=null;
            if($f['nivel']!==''){$candidates=$repo->search($f,null,true);$context=$this->enrich($candidates['items'],false,$now);$ids=[];foreach($context as $id=>$row)if($row['situacao']['nivel']===$f['nivel'])$ids[]=(int)$id;}
            $page=$repo->search($f,$ids);$enriched=$this->enrich($page['items'],$money,$now);$page['items']=array_values($enriched);
            return $page+['filters'=>$f,'money'=>$money,'categories'=>$repo->categories(),'canManage'=>AutorizacaoService::allows($permissions,'gerenciar_insumos'),'canParams'=>AutorizacaoService::allows($permissions,'configurar_reposicao')];
        });
    }
    public function detail(int $actor,int $id): array
    {
        return $this->atomic($actor,'consultar_insumos',function(array $permissions)use($actor,$id):array{
            $repo=new InsumoConsultaRepository($this->pdo);$row=$repo->detail($id);if(!$row)throw new \OutOfBoundsException('Insumo não encontrado.');$money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$row=$this->enrich([$row],$money,gmdate('Y-m-d H:i:s'))[$id];
            $scope=$permissions['consultar_historico_movimentacoes']??null;$history=array_key_exists('consultar_historico_movimentacoes',$permissions)&&in_array($scope,[null,'PROPRIAS'],true);
            return ['item'=>$row,'money'=>$money,'recent'=>$history?$repo->recent($id,$scope==='PROPRIAS'?$actor:null,$money):[],'canHistory'=>$history,'canManage'=>AutorizacaoService::allows($permissions,'gerenciar_insumos'),'canParams'=>AutorizacaoService::allows($permissions,'configurar_reposicao')];
        });
    }
}
