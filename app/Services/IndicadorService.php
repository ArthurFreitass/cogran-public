<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{IndicadorRepository,CargoPermissaoRepository,InsumoConsultaRepository};
use PDO;
final class IndicadorService
{
    public function __construct(private PDO $pdo,private array $policy){}
    public function permissions(int $actor): array
    {
        $r=new IndicadorRepository($this->pdo);$u=$r->rows('SELECT u.ativo,u.troca_senha_obrigatoria,u.bloqueado_ate,c.ativo cargo_ativo FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.id=?',[$actor]);
        if(!$u||!$u[0]['ativo']||!$u[0]['cargo_ativo']||$u[0]['troca_senha_obrigatoria']||($u[0]['bloqueado_ate']!==null&&strtotime($u[0]['bloqueado_ate'].' UTC')>time()))throw new \DomainException('Acesso negado.');
        $p=(new CargoPermissaoRepository($this->pdo))->forUser($actor);
        if(!array_key_exists('visualizar_dashboard',$p)||!in_array($p['visualizar_dashboard'],[null,'CONSUMO','REDUZIDO'],true))throw new \DomainException('Painel indisponível para este acesso.');return $p;
    }
    public static function filters(array $in): array
    {
        DadosInsumo::fields($in,['data_inicio','data_fim','insumo_id','categoria_id','horizonte']);$today=DadosConsumo::today();$f=[];
        $f['data_inicio']=DadosConsumo::date($in['data_inicio']??(new \DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d'));
        $f['data_fim']=DadosConsumo::date($in['data_fim']??$today);
        if($f['data_inicio']>$f['data_fim']||$f['data_fim']>$today)throw new \InvalidArgumentException('Confira o período: início anterior ao fim e sem datas futuras.');
        $f['dias']=(int)(new \DateTimeImmutable($f['data_inicio']))->diff(new \DateTimeImmutable($f['data_fim']))->days+1;
        $limits=require dirname(__DIR__,2).'/config/indicadores.php';if($f['dias']>$limits['max_dias'])throw new \InvalidArgumentException('Restrinja a análise a até '.$limits['max_dias'].' dias.');
        foreach(['insumo_id','categoria_id'] as $key)$f[$key]=($in[$key]??'')===''?null:DadosInsumo::integer($in[$key],1,4294967295);
        $f['horizonte']=DadosInsumo::integer($in['horizonte']??(string)$limits['horizonte'],1,366);$zone=new \DateTimeZone('America/Sao_Paulo');
        $f['inicio_utc']=(new \DateTimeImmutable($f['data_inicio'],$zone))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $f['fim_utc']=(new \DateTimeImmutable($f['data_fim'],$zone))->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        if($f['data_fim']===$today)$f['fim_utc']=gmdate('Y-m-d H:i:s',time()+1);return $f;
    }
    public static function isConsumption(array $m): bool
    {
        return $m['tipo']==='CONSUMO'||($m['tipo']==='DEVOLUCAO'&&($m['tipo_referencia']==='CONSUMO'||($m['eh_estorno']&&$m['tipo_referencia']==='DEVOLUCAO'&&$m['tipo_original']==='CONSUMO')));
    }
    public function dashboard(int $actor,array $input): array {$p=$this->permissions($actor);return $this->build($p,$input,$actor);}
    /** Rotina interna usa permissões explícitas de leitura, sem sessão/usuário administrativo fictício. */
    public function build(array $p,array $input=[],?int $actor=null): array
    {
        $f=self::filters($input);$repo=new IndicadorRepository($this->pdo);$scope=$p['visualizar_dashboard']??null;
        $stock=$scope!=='CONSUMO'&&AutorizacaoService::allows($p,'consultar_insumos');
        $consume=AutorizacaoService::allows($p,'consultar_consumo','CONSUMO');$money=$stock&&$scope===null&&AutorizacaoService::allows($p,'visualizar_valores_monetarios');
        $history=AutorizacaoService::allows($p,'consultar_historico_movimentacoes','PROPRIAS');$own=($p['consultar_historico_movimentacoes']??null)==='PROPRIAS';
        $items=($stock||$consume)?$repo->items($f):[];$limits=require dirname(__DIR__,2).'/config/indicadores.php';
        if(count($items)>$limits['max_insumos'])throw new \InvalidArgumentException('Há muitos insumos. Restrinja a categoria ou o insumo.');
        $movements=($consume||$stock||$history)?$repo->movements($f['inicio_utc'],$f['fim_utc'],array_column($items,'id')):[];
        if(count($movements)>$limits['max_movimentos'])throw new \InvalidArgumentException('Há muitas movimentações. Restrinja o período.');
        $byId=[];foreach($items as $i)$byId[$i['id']]=$i;
        $movements=array_values(array_filter($movements,static fn($m)=>isset($byId[$m['insumo_id']])));
        $groups=[];$series=[];$counts=[];$net=[];$recent=[];
        foreach($movements as $m){$i=$byId[$m['insumo_id']];
            if($history&&(!$own||(int)$m['usuario_id']===$actor)){$counts[$m['tipo']]=($counts[$m['tipo']]??0)+1;$recent[]=array_intersect_key($m,array_flip(['id','quantidade','sinal','data_hora_ocorrencia','tipo','situacao']))+['codigo'=>$i['codigo'],'nome'=>$i['nome'],'sigla'=>$i['sigla'],'casas_decimais'=>(int)$i['casas_decimais']];}
            if(self::isConsumption($m)){$v=DecimalEstoque::mul(DecimalEstoque::scaled((string)$m['quantidade']),(string)(-(int)$m['sinal']));$net[$i['id']]=DecimalEstoque::add($net[$i['id']]??'0',$v);
                $day=(new \DateTimeImmutable($m['data_hora_ocorrencia'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');
                $series[$i['sigla']][$day]=DecimalEstoque::add($series[$i['sigla']][$day]??'0',$v);
            }
        }
        if($consume)foreach($byId as $id=>$i){$unit=$i['sigla'];if(!isset($groups[$unit]))$groups[$unit]=['sum'=>'0','ausentes'=>0,'conhecidos'=>0,'places'=>(int)$i['casas_decimais']];
            if($i['criado_em']>$f['inicio_utc']||!isset($net[$id])){$groups[$unit]['ausentes']++;continue;}$groups[$unit]['sum']=DecimalEstoque::add($groups[$unit]['sum'],$net[$id]);$groups[$unit]['conhecidos']++;}
        foreach($groups as &$g){$g['consumo']=$g['ausentes']?null:DecimalEstoque::format($g['sum']);$g['cmd']=$g['ausentes']?null:DecimalEstoque::ratio($g['sum'],$f['dias'])['value'];unset($g['sum']);}unset($g);
        if(!$consume)$series=[];foreach($series as &$s)foreach($s as &$n)$n=DecimalEstoque::format($n);unset($s,$n);
        $levels=array_fill_keys(['NORMAL','REPOSICAO','CRITICO','ZERADO','INDEFINIDO'],0);$projection=[];$value=null;$turnover=null;$quality=[];
        if($stock){$bal=$repo->balances($f['fim_utc']);foreach($items as &$i){$i['saldo']=DecimalEstoque::format(DecimalEstoque::scaled((string)($bal[$i['id']]['saldo']??'0')));$i['primeiro_movimento']=$bal[$i['id']]['primeiro_movimento']??null;}unset($i);
            $at=(new \DateTimeImmutable($f['fim_utc'],new \DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s');
            // Impedir leitura ilimitada da janela de reposição antes de chamar a lógica RF015 existente.
            $ir=new InsumoConsultaRepository($this->pdo);$versions=$items?$ir->versions('insumo_parametro_reposicao',array_column($items,'id')):[];$window=1;
            foreach($versions as $v)$window=max($window,(int)($v['janela_analise_dias']??1));foreach($ir->globals($at) as $v)if($v['chave']==='janela_analise_dias')$window=max($window,(int)$v['valor']);
            $earliest=(new \DateTimeImmutable($at))->modify('-'.min(65535,$window).' days')->format('Y-m-d H:i:s');
            if(count($repo->movements($earliest,$f['fim_utc'],array_column($items,'id')))>$limits['max_movimentos'])throw new \InvalidArgumentException('Janela de reposição muito extensa para consulta interativa. Restrinja a base ou revise a configuração.');
            $items=array_values((new InsumoConsultaService($this->pdo,$this->policy))->enrich($items,$money,$at,[],$f['data_fim']));
            foreach($items as $i){$levels[$i['situacao']['nivel']]++;$pms=$i['parametros'];$pr=ProjecaoEstoque::calculate($i['saldo'],$i['consumo_liquido'],$pms['janela_analise_dias'],$pms['prazo_reposicao_dias'],$pms['dias_seguranca'],$f['data_fim']);
                $projection[]=array_intersect_key($i,array_flip(['id','codigo','nome','sigla','casas_decimais','saldo']))+['cmd'=>$i['situacao']['cmd']['value']??null,'pp'=>$i['situacao']['pp']['value']??null,'nivel'=>$i['situacao']['nivel']]+$pr;
            }
            usort($projection,static function($a,$b){$rank=['ZERADO'=>0,'CRITICO'=>1,'REPOSICAO'=>2,'INDEFINIDO'=>3,'NORMAL'=>4];return [$rank[$a['nivel']],$a['pedido']??'9999',$a['codigo']]<=>[$rank[$b['nivel']],$b['pedido']??'9999',$b['codigo']];});
            if($money&&$items){$sum='0';$complete=true;foreach($items as $i){if(($i['valor_estoque']??null)===null){$complete=false;break;}$sum=DecimalEstoque::add($sum,DecimalEstoque::scaled($i['valor_estoque']['value']));}$value=$complete?DecimalEstoque::format($sum):null;
                $costs=[];foreach($ir->versions('insumo_custo',array_column($items,'id')) as $v)$costs[$v['insumo_id']][]=$v;
                $startBalances=$repo->balances($f['inicio_utc']);$startValue='0';$endValue='0';$consumed='0';
                foreach($items as $i){$startDate=$f['data_inicio'];$c0=InsumoConsultaService::vigente($costs[$i['id']]??[],$startDate);$c1=InsumoConsultaService::vigente($costs[$i['id']]??[],$f['data_fim']);
                    if(!$c0||!$c1||$i['criado_em']>$f['inicio_utc']){$complete=false;break;}
                    $startValue=DecimalEstoque::add($startValue,DecimalEstoque::mul(DecimalEstoque::scaled((string)($startBalances[$i['id']]['saldo']??'0')),DecimalEstoque::scaled((string)$c0['custo_unitario'])));
                    $endValue=DecimalEstoque::add($endValue,DecimalEstoque::mul(DecimalEstoque::scaled($i['saldo']),DecimalEstoque::scaled((string)$c1['custo_unitario'])));
                }
                foreach($movements as $m)if(self::isConsumption($m)){$date=(new \DateTimeImmutable($m['data_hora_ocorrencia'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');$c=InsumoConsultaService::vigente($costs[$m['insumo_id']]??[],$date);if(!$c){$complete=false;break;}$consumed=DecimalEstoque::add($consumed,DecimalEstoque::mul(DecimalEstoque::mul(DecimalEstoque::scaled((string)$m['quantidade']),(string)(-(int)$m['sinal'])),DecimalEstoque::scaled((string)$c['custo_unitario'])));}
                if($consume&&$complete&&$net&&!array_sum(array_column($groups,'ausentes')))$turnover=ProjecaoEstoque::ratio(DecimalEstoque::mul($consumed,'2'),DecimalEstoque::add($startValue,$endValue),4);
            }
        }
        if(!$groups&&$consume)$quality[]='Consumo sem base suficiente no período selecionado.';
        if($consume&&array_sum(array_column($groups,'ausentes')))$quality[]='Há insumos sem base suficiente. Totais de consumo por unidade e giro não são presumidos.';
        $pending=AutorizacaoService::allows($p,'consultar_divergencias','CONSUMO')&&$scope!=='REDUZIDO'?$repo->pending():['divergencias'=>[],'ajustes'=>[],'inventarios'=>[],'producoes'=>[],'importacoes'=>[]];
        if($scope==='CONSUMO'){$pending['ajustes']=[];$pending['inventarios']=[];$pending['importacoes']=[];}
        if($f['insumo_id']!==null||$f['categoria_id']!==null)foreach(['divergencias','ajustes'] as $key)$pending[$key]=array_values(array_filter($pending[$key],static fn($r)=>isset($byId[$r['insumo_id']])));
        foreach($pending as $list)if(count($list)>5000)throw new \InvalidArgumentException('Há muitas pendências para exibir. Solicite um recorte de análise.');
        return ['filters'=>$f,'scope'=>$scope,'stock'=>$stock,'money'=>$money,'consume'=>$consume,'items'=>$items,'groups'=>$groups,'series'=>$series,'levels'=>$levels,'projection'=>$projection,'value'=>$value,'turnover'=>$turnover,'recent'=>array_slice(array_reverse($recent),0,8),'movementCounts'=>$counts,'pending'=>$pending,'quality'=>$quality,'updated'=>gmdate('Y-m-d H:i:s'),'categories'=>$repo->rows('SELECT id,nome FROM categoria ORDER BY nome,id')];
    }
}
