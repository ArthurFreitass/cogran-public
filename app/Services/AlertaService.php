<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{AlertaRepository,IndicadorRepository,CargoRepository};
use PDO;
final class AlertaService extends ServicoM2
{
    public const LABELS=['PONTO_PEDIDO'=>'Ponto de pedido','ESTOQUE_CRITICO'=>'Estoque crítico','RUPTURA'=>'Ruptura','DIVERGENCIA_PENDENTE'=>'Divergência pendente','AJUSTE_PENDENTE'=>'Ajuste além do prazo','INVENTARIO_ATRASADO'=>'Inventário atrasado','PARAMETRO_AUSENTE'=>'Parâmetro ausente','CONSUMO_PENDENTE_ANALISE'=>'Consumo pendente','IMPORTACAO_FALHA'=>'Falha de importação'];
    public function canManage(int $actor,array $p): bool
    {
        $u=(new IndicadorRepository($this->pdo))->rows('SELECT c.nome FROM usuario u JOIN cargo c ON c.id=u.cargo_id WHERE u.id=?',[$actor]);
        return AutorizacaoService::allows($p,'visualizar_dashboard')&&AutorizacaoService::allows($p,'configurar_reposicao')&&isset($u[0])&&in_array($u[0]['nome'],['Administrador','Gestor de PCP'],true);
    }
    public function settings(): array
    {
        $out=[];$now=gmdate('Y-m-d H:i:s');foreach((new AlertaRepository($this->pdo))->settingRows() as $r)if($r['vigencia_inicio']<=$now&&($r['vigencia_fim']===null||$r['vigencia_fim']>$now)){
            if(isset($out[$r['chave']]))throw new \RuntimeException('Configuração de prazos sobreposta.');$out[$r['chave']]=['dias'=>DadosInsumo::integer((string)$r['valor'],1,3660),'origem_id'=>(int)$r['id'],'usuario_id'=>(int)$r['usuario_id']];
        }return $out;
    }
    public function listing(int $actor,array $input): array
    {
        DadosInsumo::fields($input,['tipo','situacao','pagina']);$p=(new IndicadorService($this->pdo,$this->policy))->permissions($actor);$type=$input['tipo']??'';$status=$input['situacao']??'';
        if(!is_string($type)||($type!==''&&!isset(self::LABELS[$type]))||!is_string($status)||!in_array($status,['','ATIVO','RECONHECIDO','ENCERRADO'],true))throw new \InvalidArgumentException('Confira os filtros de alertas.');
        $scope=$p['visualizar_dashboard'];$allowed=[];foreach(array_keys(self::LABELS) as $t){$ok=false;
            if(in_array($t,['PONTO_PEDIDO','ESTOQUE_CRITICO','RUPTURA','PARAMETRO_AUSENTE'],true))$ok=$scope!=='CONSUMO'&&AutorizacaoService::allows($p,'consultar_insumos');
            elseif($t==='IMPORTACAO_FALHA')$ok=AutorizacaoService::allows($p,'importar_arquivos')||AutorizacaoService::allows($p,'consultar_trilha_auditoria','IMPORTACOES');
            elseif($t==='CONSUMO_PENDENTE_ANALISE')$ok=AutorizacaoService::allows($p,'consultar_consumo','CONSUMO');
            else $ok=AutorizacaoService::allows($p,'consultar_divergencias','CONSUMO');
            if($scope==='REDUZIDO')$ok=$ok&&in_array($t,['ESTOQUE_CRITICO','RUPTURA'],true);if($scope==='CONSUMO')$ok=$ok&&in_array($t,['CONSUMO_PENDENTE_ANALISE','DIVERGENCIA_PENDENTE'],true);if($ok)$allowed[]=$t;
        }
        if($type!=='')$allowed=array_values(array_intersect($allowed,[$type]));$repo=new IndicadorRepository($this->pdo);$totals=array_fill_keys(['ATIVO','RECONHECIDO','ENCERRADO'],0);foreach($repo->alertCounts($allowed) as $count)$totals[$count['situacao']]=(int)$count['total'];
        $page=DadosInsumo::integer($input['pagina']??'1',1,4294967295);$total=$status===''?array_sum($totals):$totals[$status];$pages=max(1,(int)ceil($total/25));$page=min($page,$pages);
        $rows=[];foreach($repo->alerts($allowed,$status,($page-1)*25) as $r){
            if($scope==='REDUZIDO'&&!in_array($r['tipo'],['ESTOQUE_CRITICO','RUPTURA'],true))continue;
            if($scope==='CONSUMO'&&!in_array($r['tipo'],['CONSUMO_PENDENTE_ANALISE','DIVERGENCIA_PENDENTE'],true))continue;
            // Não enviar fotografia/custos/valores internos para a interface ou API.
            $reference=$r['codigo']??'Condição operacional';$href=null;
            foreach(['insumo_id'=>['Insumo','/insumos/detalhes'],'inventario_id'=>['Inventário','/inventarios/detalhes'],'divergencia_id'=>['Divergência','/inventarios/divergencias/detalhes'],'solicitacao_ajuste_id'=>['Solicitação','/ajustes/detalhes'],'importacao_id'=>['Importação','/arquivos/detalhes'],'registro_producao_id'=>['Produção','/consumo/producao']] as $field=>$link)if(($r[$field]??null)!==null){$reference=$r['codigo']??($link[0].' #'.(int)$r[$field]);$href=$link[1].'?id='.(int)$r[$field];break;}
            $rows[]=array_intersect_key($r,array_flip(['id','tipo','situacao','data_hora_inicio','data_hora_reconhecimento','data_hora_encerramento','reconhecido_por_id','codigo','nome']))+['referencia'=>$reference,'href'=>$href];
        }
        return ['rows'=>$rows,'totals'=>$totals,'page'=>$page,'pages'=>$pages,'limited'=>false,'settings'=>$this->canManage($actor,$p)?$this->settings():[],'canManage'=>$this->canManage($actor,$p),'ready'=>(new AlertaRepository($this->pdo))->ready(),'filters'=>['tipo'=>$type,'situacao'=>$status]];
    }
    private function managed(int $actor,callable $f): array
    {
        return $this->atomic($actor,'visualizar_dashboard',function(array $p)use($actor,$f){if(!$this->canManage($actor,$p))throw new \DomainException('Seu acesso permite consultar, mas não gerenciar alertas.');$r=new AlertaRepository($this->pdo);if(!$r->ready())throw new \RuntimeException('Central disponível para consulta. A atualização de estrutura precisa ser concluída antes de gerenciar alertas.',503);return $f($r);});
    }
    public function configure(int $actor,array $in,string $key): array
    {
        DadosInsumo::fields($in,['_versao','prazo_ajuste','prazo_inventario']);return $this->managed($actor,function(AlertaRepository $r)use($actor,$in,$key){$this->checkVersion($actor,$key,$this->settings(),$in);$now=gmdate('Y-m-d H:i:s');foreach(['prazo_ajuste'=>'m7_prazo_ajuste_dias','prazo_inventario'=>'m7_prazo_inventario_dias'] as $field=>$name){$days=DadosInsumo::integer($in[$field]??null,1,3660);$id=$r->saveSetting($name,$days,$actor,$now);$r->audit($actor,$id,'ALERTA_PRAZO_CONFIGURADO',$now,['chave'=>$name,'dias'=>$days,'politica'=>'m7-provisoria-v1'],'parametro_global');}return ['configurado'=>true];});
    }
    public function formVersion(int $actor,string $key): string{return $this->version($actor,$key,$this->settings());}
    public function recognize(int $actor,int $id): array
    {
        return $this->managed($actor,function(AlertaRepository $r)use($actor,$id){$now=gmdate('Y-m-d H:i:s');$changed=$r->recognize($id,$actor,$now);if($changed)$r->audit($actor,$id,'ALERTA_RECONHECIDO',$now,['responsavel'=>$actor,'situacao'=>'RECONHECIDO']);return ['alterado'=>$changed];});
    }
    public function evaluate(int $actor): array {return $this->managed($actor,function()use($actor){return $this->reconcile($actor);});}
    public function daily(): array
    {
        $r=new AlertaRepository($this->pdo);if(!$r->ready())throw new \RuntimeException('Estrutura de alertas pendente.',503);$this->pdo->beginTransaction();
        try{(new CargoRepository($this->pdo))->lockAdministrator();$out=$this->reconcile(null);$this->pdo->commit();return $out;}catch(\Throwable $e){$this->pdo->rollBack();throw $e;}
    }
    public static function afterMovement(PDO $pdo,int $item,array $policy=[]): void
    {
        $r=new AlertaRepository($pdo);if(!$r->ready())return;
        if(!$pdo->inTransaction())throw new \LogicException('Avaliação interna exige transação da movimentação.');
        (new self($pdo,$policy))->reconcile(null,$item);
    }
    private static function refKey(string $type,array $ref): string
    {
        $prefix=['insumo_id'=>'I','inventario_id'=>'V','divergencia_id'=>'D','solicitacao_ajuste_id'=>'A','importacao_id'=>'F','registro_producao_id'=>'P','calculo_consumo_id'=>'C'];foreach($prefix as $field=>$letter)if(isset($ref[$field]))return $type.':'.$letter.$ref[$field];return $type.':GLOBAL';
    }
    private function reconcile(?int $actor,?int $onlyItem=null): array
    {
        $repo=new AlertaRepository($this->pdo);$now=gmdate('Y-m-d H:i:s');$p=['visualizar_dashboard'=>null,'consultar_insumos'=>null];if($onlyItem===null)$p['consultar_divergencias']=null;
        if($onlyItem===null)$data=(new IndicadorService($this->pdo,$this->policy))->build($p);
        else{
            // O limite da consulta interativa não pode bloquear uma movimentação legítima.
            // Reutilizar o snapshot RF015 somente do insumo já bloqueado pelo serviço M3.
            $row=(new \Cogran\Repositories\InsumoConsultaRepository($this->pdo))->detail($onlyItem);
            $data=['items'=>$row&&$row['ativo']?array_values((new InsumoConsultaService($this->pdo,$this->policy))->enrich([$row],false,$now,[],DadosConsumo::today())):[]];
        }
        $conditions=[];$unknown=[];
        $add=static function(string $type,array $ref,array $photo=[])use(&$conditions){$conditions[self::refKey($type,$ref)]=['tipo'=>$type,'ref'=>$ref,'foto'=>$photo];};
        foreach($data['items'] as $i){$ref=['insumo_id'=>(int)$i['id']];$level=$i['situacao']['nivel'];$photo=['saldo'=>$i['saldo'],'nivel'=>$level,'parametros'=>$i['parametros'],'consumo_liquido'=>$i['consumo_liquido'],'janela_inicio'=>$i['janela_inicio']];
            $type=['ZERADO'=>'RUPTURA','CRITICO'=>'ESTOQUE_CRITICO','REPOSICAO'=>'PONTO_PEDIDO'][$level]??null;if($type)$add($type,$ref,$photo);
            if(in_array($level,['INDEFINIDO','CRITICO','ZERADO'],true)&&$i['situacao']['pp']===null)$unknown[self::refKey('PONTO_PEDIDO',$ref)]=true;
            if($i['parametros']['estoque_minimo']===null)$unknown[self::refKey('ESTOQUE_CRITICO',$ref)]=true;
            if(in_array(null,$i['parametros'],true))$add('PARAMETRO_AUSENTE',$ref,$photo);
        }
        $settings=$this->settings();
        if($onlyItem===null){foreach($data['pending']['divergencias'] as $d)$add('DIVERGENCIA_PENDENTE',['divergencia_id'=>(int)$d['id']]);
            foreach($data['pending']['producoes'] as $d)$add('CONSUMO_PENDENTE_ANALISE',['registro_producao_id'=>(int)$d['id']]);
            foreach($data['pending']['importacoes'] as $d)$add('IMPORTACAO_FALHA',['importacao_id'=>(int)$d['id']]);
            foreach(['ajustes'=>['AJUSTE_PENDENTE','solicitacao_ajuste_id','data_hora_solicitacao','m7_prazo_ajuste_dias'],'inventarios'=>['INVENTARIO_ATRASADO','inventario_id','criado_em','m7_prazo_inventario_dias']] as $list=>$spec){foreach($data['pending'][$list] as $d){$ref=[$spec[1]=>(int)$d['id']];if(!isset($settings[$spec[3]])){$unknown[self::refKey($spec[0],$ref)]=true;continue;}if(strtotime($d[$spec[2]].' UTC')<time()-86400*$settings[$spec[3]]['dias'])$add($spec[0],$ref,['prazo'=>$settings[$spec[3]],'origem'=>$d[$spec[2]]]);}}
            // Sem inventário aberto, avaliar o ciclo a partir do último encerramento comprovado.
            if(!$data['pending']['inventarios']&&isset($settings['m7_prazo_inventario_dias'])){$last=(new IndicadorRepository($this->pdo))->rows("SELECT id,concluido_em FROM inventario WHERE situacao='ENCERRADO' ORDER BY concluido_em DESC,id DESC LIMIT 1");if($last&&strtotime($last[0]['concluido_em'].' UTC')<time()-86400*$settings['m7_prazo_inventario_dias']['dias'])$add('INVENTARIO_ATRASADO',['inventario_id'=>(int)$last[0]['id']],['prazo'=>$settings['m7_prazo_inventario_dias'],'ultimo_encerramento'=>$last[0]['concluido_em']]);}
        }
        $new=0;$closed=0;
        foreach($repo->active() as $a){if($onlyItem!==null&&((int)($a['insumo_id']??0)!==$onlyItem))continue;$ref=array_filter(array_intersect_key($a,array_flip(['insumo_id','inventario_id','divergencia_id','solicitacao_ajuste_id','importacao_id','registro_producao_id','calculo_consumo_id'])),static fn($v)=>$v!==null);$k=self::refKey($a['tipo'],$ref);
            if(isset($conditions[$k])){unset($conditions[$k]);continue;}if(isset($unknown[$k]))continue;
            if(($a['tipo']==='AJUSTE_PENDENTE'&&!isset($settings['m7_prazo_ajuste_dias']))||($a['tipo']==='INVENTARIO_ATRASADO'&&!isset($settings['m7_prazo_inventario_dias'])))continue;
            $repo->close((int)$a['id'],$now);$repo->audit($actor,(int)$a['id'],'ALERTA_ENCERRADO',$now,['situacao'=>'ENCERRADO','motivo'=>'Condição não mais constatada na avaliação','politica'=>'m7-provisoria-v1']);$closed++;
        }
        foreach($conditions as $c){$id=$repo->create($c['tipo'],$c['ref'],$now,$c['foto']+['politica'=>'m7-provisoria-v1','avaliado_em'=>$now]);$repo->audit($actor,$id,'ALERTA_GERADO',$now,['tipo'=>$c['tipo'],'referencia'=>$c['ref'],'avaliacao'=>$actor===null?'INTERNA':'MANUAL']);$new++;}
        return ['novos'=>$new,'encerrados'=>$closed,'prazos_configurados'=>count($settings)];
    }
}
