<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{InventarioRepository,MovimentacaoRepository,CargoPermissaoRepository};
use PDO;

final class InventarioService extends ServicoM2
{
    private InventarioRepository $repo;
    private array $inventoryPolicy;
    private bool $globalPolicy;
    private $clock;
    public function __construct(PDO $pdo,array $policy,?array $inventoryPolicy=null,?callable $clock=null)
    {
        parent::__construct($pdo,$policy);$this->repo=new InventarioRepository($pdo);
        $this->globalPolicy=$inventoryPolicy===null;
        $this->repo->assertSchema();$this->inventoryPolicy=DadosInventario::policy($inventoryPolicy??require dirname(__DIR__,2).'/config/inventarios.php');
        $this->clock=$clock;
    }
    private function now(): string {return $this->clock!==null?($this->clock)():gmdate('Y-m-d H:i:s');}
    protected function atomic(int $actor,string $permission,callable $operation,?string $scope=null): array
    {
        return parent::atomic($actor,$permission,function(array $p)use($operation):array{
            if($this->globalPolicy)$this->inventoryPolicy=ParametroGlobalRuntime::inventory($this->pdo,require dirname(__DIR__,2).'/config/inventarios.php',$this->now());return $operation($p);
        },$scope);
    }
    private function readPermission(int $actor): string
    {
        $p=(new CargoPermissaoRepository($this->pdo))->forUser($actor);
        foreach(['consultar_divergencias','encerrar_inventario','realizar_inventario'] as $code)if(AutorizacaoService::allows($p,$code))return $code;
        if(AutorizacaoService::allows($p,'consultar_divergencias','CONSUMO'))return 'consultar_divergencias';
        throw new \DomainException('Seu escopo não autoriza a consulta de inventários.');
    }
    private function currentPolicy(array $v): array
    {
        if(!is_string($v['politica_snapshot']))throw new EstruturaInventarioPendenteException('Inventário legado sem política histórica. Necessária análise autorizada.');
        return DadosInventario::policy(json_decode($v['politica_snapshot'],true,512,JSON_THROW_ON_ERROR));
    }
    private function state(int $id,bool $money=true): array
    {
        $v=$this->repo->byId($id,true);return ['inventory'=>$v,'items'=>$this->repo->items($id,$money),'counts'=>$this->repo->counts($id),'responsible'=>$this->repo->responsible($id)];
    }
    public function newForm(int $actor,string $key): array
    {
        return $this->atomic($actor,'realizar_inventario',function()use($actor,$key):array{
            $operation=bin2hex(random_bytes(24));return $this->repo->catalogs()+['operation'=>$operation,'version'=>$this->version($actor,$key,['RF024',$operation]),'inventoryPolicy'=>$this->inventoryPolicy];
        });
    }
    public function open(int $actor,array $in,string $key): int
    {
        return $this->atomic($actor,'realizar_inventario',function()use($actor,$in,$key):array{
            DadosInsumo::fields($in,['_versao','_operacao','tipo','escopo_tipo','categoria_id','insumos','responsaveis','motivo','confirmar']);
            $op=DadosInsumo::text($in,'_operacao',48,true);if(!preg_match('/\A[a-f0-9]{48}\z/',$op))throw new \InvalidArgumentException('Formulário de abertura inválido.');
            $this->checkVersion($actor,$key,['RF024',$op],$in);
            if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme a abertura e o corte.');
            $type=DadosInventario::choice($in['tipo']??null,['QUINZENAL','EXTRAORDINARIO']);$scope=DadosInventario::choice($in['escopo_tipo']??null,['TODOS','CATEGORIA','LISTA']);
            $category=$scope==='CATEGORIA'?DadosInsumo::integer($in['categoria_id']??null,1,4294967295):null;
            $ids=DadosInventario::ids($in['insumos']??[],$scope==='LISTA');if($scope!=='LISTA'&&$ids)throw new \InvalidArgumentException('Lista de insumos incompatível com o escopo.');
            if($scope!=='CATEGORIA'&&($in['categoria_id']??'')!=='')throw new \InvalidArgumentException('Categoria incompatível com o escopo.');
            $people=DadosInventario::ids($in['responsaveis']??[]);$reason=DadosInventario::note($in,'motivo',1000,$type==='EXTRAORDINARIO');
            $hash=hash_hmac('sha256','RF024:'.$actor.':'.$op,$key);$signature=hash('sha256',json_encode([$type,$scope,$category,$ids,$people,$reason],JSON_THROW_ON_ERROR));
            $existing=$this->repo->opening($hash);
            if($existing){if(!hash_equals($existing['assinatura_abertura'],$signature))throw new ConflitoEdicaoException('Esta confirmação já foi utilizada com outros dados.');return ['id'=>(int)$existing['id']];}
            $catalog=$this->repo->catalogs();$eligible=array_map('intval',array_column($catalog['people'],'id'));
            if(array_diff($people,$eligible))throw new \InvalidArgumentException('Responsável inativo ou sem permissão de contagem.');
            $selected=$this->repo->selected($scope,$category,$ids);
            if(!$selected||($scope==='LISTA'&&count($selected)!==count($ids)))throw new \InvalidArgumentException('O escopo está vazio ou contém insumo indisponível.');
            $selectedIds=array_map('intval',array_column($selected,'id'));
            if($this->repo->overlapping($selectedIds))throw new ConflitoEdicaoException('Há inventário aberto ou em contagem para este escopo.');
            $now=$this->now();$date=(new \DateTimeImmutable($now,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d');$snapshots=[];
            foreach($selected as $item){
                $state=(new MovimentacaoRepository($this->pdo))->state((int)$item['id']);$cost=$this->repo->cost((int)$item['id'],$date);
                $snapshots[]=['insumo_id'=>(int)$item['id'],'saldo_virtual_corte'=>$state['saldo'],'codigo_corte'=>$item['codigo'],'nome_corte'=>$item['nome'],'categoria_id_corte'=>$item['categoria_id'],'categoria_nome_corte'=>$item['categoria_nome'],'unidade_sigla_corte'=>$item['sigla'],'casas_decimais_corte'=>$item['casas_decimais'],'custo_unitario_corte'=>$cost['custo_unitario']??null,'custo_id_corte'=>$cost['id']??null,'movimento_corte_id'=>$state['ultimo_id']];
            }
            $v=['tipo'=>$type,'situacao'=>'ABERTO','escopo_tipo'=>$scope,'categoria_id'=>$category,'data_hora_corte'=>$now,'motivo'=>$reason===''?null:$reason,'criado_por_id'=>$actor,'criado_em'=>$now,'chave_abertura'=>$hash,'assinatura_abertura'=>$signature,'politica_snapshot'=>json_encode($this->inventoryPolicy,JSON_THROW_ON_ERROR)];
            $id=$this->repo->create($v,$people,$snapshots);
            // Não copiar chaves de requisição nem valores monetários para o evento de abertura.
            $this->audit->domainChanged($actor,$id,'INVENTARIO_ABERTO','inventario',null,['tipo'=>$type,'escopo_tipo'=>$scope,'insumos'=>$selectedIds,'responsaveis'=>$people,'data_hora_corte'=>$now,'politica'=>$this->inventoryPolicy],$now);return ['id'=>$id];
        })['id'];
    }
    public function search(int $actor,array $input): array
    {
        return $this->atomic($actor,$this->readPermission($actor),function(array $permissions)use($input):array{
            DadosInsumo::fields($input,['tipo','situacao','responsavel_id','insumo_id','data_inicio','data_fim','pagina']);$f=[];
            foreach(['tipo'=>['QUINZENAL','EXTRAORDINARIO'],'situacao'=>['ABERTO','EM_CONTAGEM','ENCERRADO','CANCELADO']] as $k=>$choices)if(($input[$k]??'')!=='')$f[$k]=DadosInventario::choice($input[$k],$choices);
            foreach(['responsavel_id','insumo_id'] as $k)if(($input[$k]??'')!=='')$f[$k]=DadosInsumo::integer($input[$k],1,4294967295);
            $start=DadosInventario::date($input['data_inicio']??null);$end=DadosInventario::date($input['data_fim']??null);if($start!==null&&$end!==null&&$start>$end)throw new \InvalidArgumentException('Período invertido.');
            foreach(['inicio'=>$start,'fim'=>$end] as $k=>$date)if($date!==null){$d=new \DateTimeImmutable($date,new \DateTimeZone('America/Sao_Paulo'));if($k==='fim')$d=$d->modify('+1 day');$f[$k]=$d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
            $page=($input['pagina']??'')===''?1:DadosInsumo::integer($input['pagina'],1,1000000);
            return $this->repo->search($f,$page)+['input'=>$input,'canOpen'=>AutorizacaoService::allows($permissions,'realizar_inventario')];
        },'CONSUMO');
    }
    public function detail(int $actor,int $id,string $key): array
    {
        return $this->atomic($actor,$this->readPermission($actor),function(array $permissions)use($actor,$id,$key):array{
            if(!AutorizacaoService::allows($permissions,'consultar_divergencias')&&!AutorizacaoService::allows($permissions,'realizar_inventario')&&!AutorizacaoService::allows($permissions,'encerrar_inventario')){
                $v=$this->repo->byId($id);return ['inventory'=>$v,'items'=>[],'counts'=>[],'responsible'=>$this->repo->responsible($id),'limited'=>true,'blind'=>true,'money'=>false,'canClose'=>false,'canCount'=>false];
            }
            $money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$s=$this->state($id,$money);$policy=$s['inventory']['politica_snapshot']===null?null:$this->currentPolicy($s['inventory']);
            $active=in_array($s['inventory']['situacao'],['ABERTO','EM_CONTAGEM'],true);$canClose=AutorizacaoService::allows($permissions,'encerrar_inventario');$blind=$active&&($policy['contagem_cega']??true)&&!$canClose;
            $version=$this->version($actor,$key,['RF024-ESTADO',$s]);
            if($blind)foreach($s['items'] as &$item){unset($item['saldo_virtual_corte'],$item['custo_unitario_corte'],$item['custo_id_corte'],$item['movimento_corte_id']);}unset($item);
            $history=[];if(!$active){
                $history=['divergences'=>$this->repo->inventoryDivergences($id,$money),'events'=>$this->repo->events('inventario',$id),'comparisons'=>[],'requests'=>(new \Cogran\Repositories\AjusteRepository($this->pdo))->forInventory($id)];
                foreach($s['items'] as $it)$history['comparisons'][(int)$it['id']]=$this->repo->previous($id,(int)$it['insumo_id'],$money);
            }
            return $s+$history+['version'=>$version,'money'=>$money&&!$blind,'blind'=>$blind,'inventoryPolicy'=>$policy,'canClose'=>$canClose,'canCount'=>AutorizacaoService::allows($permissions,'realizar_inventario')&&($canClose||in_array($actor,array_map('intval',array_column($s['responsible'],'usuario_id')),true))];
        },'CONSUMO');
    }
    private function active(array $s): array
    {
        if(!in_array($s['inventory']['situacao'],['ABERTO','EM_CONTAGEM'],true))throw new ConflitoEdicaoException('O inventário não aceita novas contagens ou encerramento.');
        $p=$this->currentPolicy($s['inventory']);
        foreach($s['items'] as $i)if($i['casas_decimais_corte']===null||$i['codigo_corte']===null)throw new EstruturaInventarioPendenteException('Fotografia histórica incompleta; solicite análise autorizada.');return $p;
    }
    private function counter(int $actor,array $permissions,array $s): void
    {
        if(!AutorizacaoService::allows($permissions,'encerrar_inventario')&&!in_array($actor,array_map('intval',array_column($s['responsible'],'usuario_id')),true))throw new \DomainException('Você não foi designado para esta contagem.');
    }
    private function latest(array $counts): array {$out=[];foreach($counts as $c)$out[(int)$c['inventario_item_id']]=$c;return $out;}
    private function countProjection(array $s,bool $blind): array
    {
        foreach($s['items'] as &$it){unset($it['custo_unitario_corte'],$it['custo_id_corte'],$it['movimento_corte_id']);if($blind)unset($it['saldo_virtual_corte']);}unset($it);return $s;
    }
    public function countForm(int $actor,int $id,string $key,int $page=1): array
    {
        return $this->atomic($actor,'realizar_inventario',function(array $permissions)use($actor,$id,$key,$page):array{
            $s=$this->state($id,false);$p=$this->active($s);$this->counter($actor,$permissions,$s);$version=$this->version($actor,$key,['RF025',$s]);$latest=$this->latest($s['counts']);
            $projection=$this->countProjection($s,$p['contagem_cega']);$itemsTotal=count($s['items']);$pages=max(1,(int)ceil($itemsTotal/50));$page=max(1,min($pages,$page));$projection['items']=array_slice($projection['items'],($page-1)*50,50);
            return $projection+['version'=>$version,'latest'=>$latest,'counted'=>count($latest),'blind'=>$p['contagem_cega'],'itemsTotal'=>$itemsTotal,'pages'=>$pages,'page'=>$page,'input'=>['id'=>(string)$id]];
        });
    }
    public function start(int $actor,int $id,array $in,string $key): void
    {
        $this->atomic($actor,'realizar_inventario',function(array $permissions)use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','confirmar']);$s=$this->state($id,false);$this->active($s);$this->counter($actor,$permissions,$s);$this->checkVersion($actor,$key,['RF025',$s],$in);
            if($s['inventory']['situacao']!=='ABERTO')throw new ConflitoEdicaoException('A contagem já foi iniciada.');
            if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme o início.');
            $this->repo->transition($id,'EM_CONTAGEM');$this->audit->domainChanged($actor,$id,'INVENTARIO_CONTAGEM_INICIADA','inventario',null,['situacao'=>'EM_CONTAGEM'],$this->now());return [];
        });
    }
    public function count(int $actor,int $id,array $in,string $key): void
    {
        $this->atomic($actor,'realizar_inventario',function(array $permissions)use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','contagens']);$s=$this->state($id,false);$this->active($s);$this->counter($actor,$permissions,$s);$this->checkVersion($actor,$key,['RF025',$s],$in);
            if(!is_array($in['contagens']??null)||count($in['contagens'])>5000)throw new \InvalidArgumentException('Folha de contagem inválida.');
            $items=[];foreach($s['items'] as $it)$items[(int)$it['id']]=$it;$latest=$this->latest($s['counts']);$new=[];
            foreach($in['contagens'] as $rawId=>$row){
                $itemId=DadosInsumo::integer((string)$rawId,1,4294967295);if(!isset($items[$itemId])||!is_array($row))throw new \InvalidArgumentException('Contagem fora do escopo.');
                DadosInsumo::fields($row,['quantidade','observacao']);$raw=DadosInsumo::text($row,'quantidade',80);$note=DadosInventario::note($row,'observacao',255);
                if($raw===''){if($note!=='')throw new \InvalidArgumentException('Informe a quantidade para salvar uma observação.');continue;}
                $quantity=DadosInsumo::decimal($raw,(int)$items[$itemId]['casas_decimais_corte']);$version=(int)($latest[$itemId]['versao']??0)+1;
                if($version>65535)throw new \InvalidArgumentException('Limite de versões atingido.');$new[]=[$itemId,$version,$quantity,$note];
            }
            if(!$new)throw new \InvalidArgumentException('Informe ao menos uma quantidade. Campos vazios não são zero.');$now=$this->now();
            if($s['inventory']['situacao']==='ABERTO')$this->repo->transition($id,'EM_CONTAGEM');
            foreach($new as [$itemId,$version,$quantity,$note]){
                $countId=$this->repo->saveCount($itemId,$version,$quantity,$note,$actor,$now);
                $this->audit->domainChanged($actor,$countId,$version===1?'CONTAGEM_REGISTRADA':'RECONTAGEM_REGISTRADA','contagem_fisica',null,['inventario_id'=>$id,'inventario_item_id'=>$itemId,'versao'=>$version,'quantidade'=>$quantity,'observacao'=>$note],$now);
            }
            return [];
        });
    }
    private function appraisal(array $s): array
    {
        $p=$this->active($s);$latest=$this->latest($s['counts']);$out=[];$missing=0;$recounts=0;
        foreach($s['items'] as $it){$c=$latest[(int)$it['id']]??null;$d=ApuracaoInventario::calculate($it,$c,$p);$needs=$d['classificacao_tolerancia']==='FORA'&&$p['exigir_recontagem_fora']&&(int)$c['versao']<2;
            if($c===null)$missing++;if($needs)$recounts++;$out[]=['item'=>$it,'count'=>$c,'appraisal'=>$d,'needsRecount'=>$needs];}
        return ['preview'=>$out,'missing'=>$missing,'recounts'=>$recounts,'inventoryPolicy'=>$p];
    }
    public function closeForm(int $actor,int $id,string $key): array
    {
        return $this->atomic($actor,'encerrar_inventario',function(array $permissions)use($actor,$id,$key):array{
            $s=$this->state($id);$a=$this->appraisal($s);$money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$version=$this->version($actor,$key,['RF026',$s]);
            if(!$money){foreach($s['items'] as &$it)unset($it['custo_unitario_corte']);unset($it);foreach($a['preview'] as &$r){unset($r['item']['custo_unitario_corte'],$r['appraisal']['valor_divergencia'],$r['appraisal']['valor_aproximado']);}unset($r);}
            return $s+$a+compact('money','version');
        });
    }
    public function close(int $actor,int $id,array $in,string $key): void
    {
        $this->atomic($actor,'encerrar_inventario',function()use($actor,$id,$in,$key):array{
            DadosInsumo::fields($in,['_versao','confirmar','confirmar_nao_contados']);$s=$this->state($id);$a=$this->appraisal($s);$this->checkVersion($actor,$key,['RF026',$s],$in);
            if($s['inventory']['situacao']!=='EM_CONTAGEM')throw new \InvalidArgumentException('Inicie a contagem antes de encerrar.');
            if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme o encerramento sem ajuste automático.');
            if($a['missing']&&($in['confirmar_nao_contados']??null)!=='1')throw new \InvalidArgumentException('Confirme explicitamente os itens não contados.');
            if($a['recounts'])throw new \InvalidArgumentException('Realize a segunda contagem dos itens fora da tolerância antes de encerrar.');$now=$this->now();
            foreach($a['preview'] as $r)$this->repo->saveDivergence((int)$r['item']['id'],$r['appraisal']);
            $this->repo->transition($id,'ENCERRADO',$actor,$now);$this->audit->domainChanged($actor,$id,'INVENTARIO_ENCERRADO','inventario',['situacao'=>$s['inventory']['situacao']],['situacao'=>'ENCERRADO','nao_contados'=>$a['missing'],'itens'=>count($a['preview']),'ajuste_automatico'=>false],$now);return [];
        });
    }
    public function divergences(int $actor,array $input): array
    {
        return $this->atomic($actor,'consultar_divergencias',function(array $permissions)use($input):array{
            DadosInsumo::fields($input,['inventario_id','insumo_id','categoria_id','tolerancia','tratamento','data_inicio','data_fim','ordem','pagina']);$f=[];$money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');
            foreach(['inventario_id','insumo_id','categoria_id'] as $k)if(($input[$k]??'')!=='')$f[$k]=DadosInsumo::integer($input[$k],1,4294967295);
            foreach(['tolerancia'=>['SEM_DIVERGENCIA','DENTRO','FORA','NAO_CONTADO'],'tratamento'=>['EM_TRATAMENTO','TRATADA']] as $k=>$choices)if(($input[$k]??'')!=='')$f[$k]=DadosInventario::choice($input[$k],$choices);
            $f['ordem']=DadosInventario::choice($input['ordem']??'id',$money?['id','percentual','quantidade','valor']:['id','percentual','quantidade']);
            $start=DadosInventario::date($input['data_inicio']??null);$end=DadosInventario::date($input['data_fim']??null);if($start!==null&&$end!==null&&$start>$end)throw new \InvalidArgumentException('Período invertido.');
            foreach(['inicio'=>$start,'fim'=>$end] as $k=>$date)if($date!==null){$d=new \DateTimeImmutable($date,new \DateTimeZone('America/Sao_Paulo'));if($k==='fim')$d=$d->modify('+1 day');$f[$k]=$d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
            return $this->repo->divergences($f,($input['pagina']??'')===''?1:DadosInsumo::integer($input['pagina'],1,1000000),$money)+['money'=>$money,'input'=>$input];
        });
    }
    public function analysis(int $actor,int $id,string $key): array
    {
        return $this->atomic($actor,'consultar_divergencias',function(array $permissions)use($actor,$id,$key):array{
            $money=AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$d=$this->repo->divergence($id,$money,true);$previous=$this->repo->previous((int)$d['inventario_id'],(int)$d['insumo_id'],$money);
            $movements=[];$canHistory=AutorizacaoService::allows($permissions,'consultar_historico_movimentacoes','PROPRIAS');
            if($canHistory)$movements=$this->repo->periodMovements((int)$d['insumo_id'],(int)($previous['movimento_corte_id']??0),(int)$d['movimento_corte_id'],AutorizacaoService::allows($permissions,'consultar_historico_movimentacoes')?null:$actor);
            return ['divergence'=>$d,'counts'=>$this->repo->counts((int)$d['inventario_id']),'responsible'=>$this->repo->responsible((int)$d['inventario_id']),'previous'=>$previous,'movements'=>$movements,'canHistory'=>$canHistory,'money'=>$money,'causes'=>$this->repo->causes(),'events'=>$this->repo->events('divergencia',$id),'requests'=>(new \Cogran\Repositories\AjusteRepository($this->pdo))->forDivergence($id),'canClassify'=>AutorizacaoService::allows($permissions,'encerrar_inventario'),'canRequest'=>AutorizacaoService::allows($permissions,'solicitar_ajuste'),'version'=>$this->version($actor,$key,['RF027',$d])];
        });
    }
    public function classify(int $actor,int $id,array $in,string $key): void
    {
        $this->atomic($actor,'consultar_divergencias',function(array $permissions)use($actor,$id,$in,$key):array{
            if(!AutorizacaoService::allows($permissions,'encerrar_inventario'))throw new \DomainException('Classificação não autorizada.');
            DadosInsumo::fields($in,['_versao','causa_divergencia_id','observacao']);$d=$this->repo->divergence($id,AutorizacaoService::allows($permissions,'visualizar_valores_monetarios'),true);$this->checkVersion($actor,$key,['RF027',$d],$in);
            $cause=DadosInsumo::integer($in['causa_divergencia_id']??null,1,4294967295);if(!in_array($cause,array_map('intval',array_column($this->repo->causes(),'id')),true))throw new \InvalidArgumentException('Selecione uma causa ativa.');
            $note=DadosInventario::note($in,'observacao',1000,true);$now=$this->now();$this->repo->classify($id,$cause,$actor,$now);$this->audit->domainChanged($actor,$id,'DIVERGENCIA_CLASSIFICADA','divergencia',['causa_divergencia_id'=>$d['causa_divergencia_id']],['causa_divergencia_id'=>$cause,'observacao'=>$note],$now);return [];
        });
    }
    public function cancel(int $actor,int $id,array $input,string $key): void
    {
        $this->atomic($actor,'encerrar_inventario',function(array $permissions)use($actor,$id,$input,$key):array{
            DadosInsumo::fields($input,['_versao','confirmar','motivo']);$s=$this->state($id,AutorizacaoService::allows($permissions,'visualizar_valores_monetarios'));$this->checkVersion($actor,$key,['RF024-ESTADO',$s],$input);$this->currentPolicy($s['inventory']);
            if(!in_array($s['inventory']['situacao'],['ABERTO','EM_CONTAGEM'],true))throw new ConflitoEdicaoException('Apenas inventários ativos podem ser cancelados.');
            if(($input['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme o cancelamento.');$reason=DadosInventario::note($input,'motivo',1000,true);$now=$this->now();
            $this->repo->transition($id,'CANCELADO',$actor,$now);$this->audit->domainChanged($actor,$id,'INVENTARIO_CANCELADO','inventario',['situacao'=>$s['inventory']['situacao']],['situacao'=>'CANCELADO','motivo'=>$reason],$now);return [];
        });
    }
}
