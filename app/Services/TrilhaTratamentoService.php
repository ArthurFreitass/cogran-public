<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;

/** Recebe somente eventos já autorizados pelo serviço de domínio. Resolve nomes em lote. */
final class TrilhaTratamentoService
{
    public function __construct(private PDO $pdo) {}
    public function present(array $events,array $data): array
    {
        $ctx=['limited'=>$data['limited']??false,'money'=>$data['money']??AutorizacaoService::allows($data['permissions']??[],'visualizar_valores_monetarios'),'users'=>[],'items'=>[]];
        $users=[];$itemIds=[];foreach($events as $e)if(isset($e['usuario_id']))$users[]=(int)$e['usuario_id'];
        $items=$data['items']??[];if(isset($data['request'])){$r=$data['request'];$items[]=['insumo_id'=>$r['insumo_id'],'codigo_corte'=>$r['codigo_insumo_solicitado']??null,'nome_corte'=>$r['nome_insumo_solicitado']??null,'unidade_sigla_corte'=>$r['unidade_sigla_solicitada']??null,'casas_decimais_corte'=>$r['casas_decimais_solicitadas']??null];}
        if(isset($data['divergence']))$items[]=$data['divergence'];
        foreach($items as $it)if(isset($it['insumo_id'])){$ctx['itemId']=(string)$it['insumo_id'];$ctx['items'][$ctx['itemId']]=['label'=>trim(($it['codigo_corte']??'').' · '.($it['nome_corte']??''),' ·')?:'Insumo #'.$it['insumo_id'],'unit'=>$it['unidade_sigla_corte']??'','precision'=>$it['casas_decimais_corte']??null];if(isset($it['id'])&&!isset($data['divergence']))$ctx['inventoryItems'][(string)$it['id']]=$ctx['items'][$ctx['itemId']]['label'];}
        // Não selecionar payloads ou identidades fora dos eventos permitidos. Sem N+1.
        foreach($events as $e){try{$v=json_decode((string)($e['valores_posteriores']??''),true,32,JSON_THROW_ON_ERROR);}catch(\Throwable $err){continue;}if(!is_array($v))continue;
            if(!$ctx['limited']){foreach((array)($v['responsaveis']??[]) as $id)if(is_int($id)||(is_string($id)&&ctype_digit($id)))$users[]=(int)$id;foreach((array)($v['insumos']??[]) as $id)if(is_int($id)||(is_string($id)&&ctype_digit($id)))$itemIds[]=(int)$id;if(isset($v['insumo_id'])&&(is_int($v['insumo_id'])||(is_string($v['insumo_id'])&&ctype_digit($v['insumo_id']))))$itemIds[]=(int)$v['insumo_id'];}}
        foreach($data['calculations']??[] as $c){try{$photo=json_decode((string)($c['fotografia']??''),true,32,JSON_THROW_ON_ERROR);}catch(\Throwable $err){continue;}if(is_array($photo))$ctx['items'][(string)$c['insumo_id']]=['label'=>$photo['codigo']??'Insumo #'.$c['insumo_id'],'unit'=>$photo['unidade']??'','precision'=>$photo['precisao']??null];}
        $itemIds=array_values(array_diff(array_unique($itemIds),array_map('intval',array_keys($ctx['items']))));if($itemIds){$s=$this->pdo->prepare('SELECT id,codigo,nome FROM insumo WHERE id IN('.implode(',',array_fill(0,count($itemIds),'?')).')');$s->execute($itemIds);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $i)$ctx['items'][(string)$i['id']]=['label'=>$i['codigo'].' · '.$i['nome'].' (cadastro atual)','unit'=>''];}
        if(count($ctx['items'])>1)unset($ctx['itemId']); // Nunca atribuir a unidade do último item a uma política de vários insumos.
        $users=array_values(array_unique(array_filter($users)));if($users){$s=$this->pdo->prepare('SELECT id,nome FROM usuario WHERE id IN('.implode(',',array_fill(0,count($users),'?')).')');$s->execute($users);foreach($s->fetchAll(PDO::FETCH_ASSOC) as $u)$ctx['users'][(string)$u['id']]=$u['nome'].' (Usuário #'.$u['id'].', nome atual)';}
        return TrilhaTratamento::present($events,$ctx);
    }
}
