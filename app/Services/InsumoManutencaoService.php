<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{InsumoManutencaoRepository,InsumoConsultaRepository,InsumoRepository,CatalogoInsumoRepository};
use InvalidArgumentException;
use DomainException;

final class InsumoManutencaoService extends ServicoM2
{
    private const PARAMS=['estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias'];
    private function snapshot(int $id,bool $money): array
    {
        $r=new InsumoManutencaoRepository($this->pdo);$item=$r->find($id);if(!$item)throw new \OutOfBoundsException('Insumo não encontrado.');$q=new InsumoConsultaRepository($this->pdo);
        return ['item'=>$item,'movements'=>$r->hasMovements($id),'costs'=>$money?$q->versions('insumo_custo',[$id],true):[],'params'=>$q->versions('insumo_parametro_reposicao',[$id],true)];
    }
    private function nextDate(array $history): string
    {
        $date=gmdate('Y-m-d');if($history){$last=end($history);if($last['vigencia_inicio']>=$date)$date=(new \DateTimeImmutable($last['vigencia_inicio'],new \DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');}return $date;
    }
    public function form(int $actor,int $id,string $mode,string $key): array
    {
        if(!in_array($mode,['edit','state','params'],true))throw new InvalidArgumentException('Operação inválida.');
        return $this->atomic($actor,$mode==='params'?'configurar_reposicao':'gerenciar_insumos',function(array $permissions)use($actor,$id,$mode,$key):array{
            $money=$mode==='edit'&&AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$state=$this->snapshot($id,$money);$values=$state['item'];$tail=end($state['params']);foreach(self::PARAMS as $f)$values[$f]=$tail[$f]??'';
            if(strpos((string)$values['estoque_minimo'],'.')!==false)$values['estoque_minimo']=rtrim(rtrim((string)$values['estoque_minimo'],'0'),'.');
            if($money){$tailCost=end($state['costs']);$values['custo_unitario']=$tailCost['custo_unitario']??'';}
            $options=[];
            foreach(['categories'=>'categoria','units'=>'unidade_medida'] as $name=>$table){
                $catalog=new CatalogoInsumoRepository($this->pdo,$table);$list=$catalog->active();$field=$table==='categoria'?'categoria_id':'unidade_medida_id';
                $current=$catalog->find((int)$values[$field]);if($current&&!$current['ativo']){$current['nome'].=' (inativa — vínculo atual)';$list[]=$current;}$options[$name]=$list;
            }
            return ['target'=>$state['item'],'values'=>$values,'version'=>$this->version($actor,$key,[$mode,$state]),'movements'=>$state['movements'],'money'=>$money,'canParams'=>AutorizacaoService::allows($permissions,'configurar_reposicao'),'costDate'=>$this->nextDate($state['costs']),'paramDate'=>$this->nextDate($state['params']),
                'costs'=>$state['costs'],'parameterHistory'=>$state['params']]+$options;
        });
    }
    private function versionDate($raw,array $history): string
    {
        if(!is_string($raw))throw new InvalidArgumentException('Informe a data de vigência.');$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$raw,new \DateTimeZone('UTC'));
        if(!$d||$d->format('Y-m-d')!==$raw||$raw<$this->nextDate($history)||$raw>'9999-12-30')throw new InvalidArgumentException('Vigência inválida: use a primeira data disponível ou posterior, sem substituir uma versão do mesmo dia.');
        $end=null;foreach($history as $r){if($end!==null&&$r['vigencia_inicio']<=$end)throw new InvalidArgumentException('Histórico possui vigências sobrepostas. Solicite revisão.');$end=$r['vigencia_fim']??'9999-12-31';}
        return $raw;
    }
    private function append(int $actor,int $id,string $table,array $history,array $data,string $date,string $now): void
    {
        $repo=new InsumoManutencaoRepository($this->pdo);$tail=$history?end($history):null;
        if($tail){$end=(new \DateTimeImmutable($date,new \DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
            if($tail['vigencia_fim']===null||$tail['vigencia_fim']>$end){$repo->closeVersion($table,(int)$tail['id'],$end);$this->audit->domainChanged($actor,(int)$tail['id'],'VIGENCIA_ENCERRADA',$table,['vigencia_fim'=>$tail['vigencia_fim']],['vigencia_fim'=>$end,'insumo_id'=>$id],$now);}
        }
        $insert=new InsumoRepository($this->pdo);$version=$table==='insumo_custo'?$insert->cost($id,$data['custo_unitario'],$actor,$date):$insert->parameters($id,$data,$actor,$date);
        $this->audit->domainChanged($actor,$version,$table==='insumo_custo'?'CUSTO_VERSIONADO':'REPOSICAO_VERSIONADA',$table,$tail,$data+['insumo_id'=>$id,'vigencia_inicio'=>$date,'vigencia_fim'=>null],$now);
    }
    public function save(int $actor,int $id,string $mode,array $input,string $key): array
    {
        if(!in_array($mode,['edit','state','params'],true))throw new InvalidArgumentException('Operação inválida.');
        return $this->atomic($actor,$mode==='params'?'configurar_reposicao':'gerenciar_insumos',function(array $permissions)use($actor,$id,$mode,$input,$key):array{
            $money=$mode==='edit'&&AutorizacaoService::allows($permissions,'visualizar_valores_monetarios');$s=$this->snapshot($id,$money);$old=$s['item'];$this->checkVersion($actor,$key,[$mode,$s],$input);
            if(($input['confirmar']??null)!=='1')throw new InvalidArgumentException('Confirme a operação.');$now=gmdate('Y-m-d H:i:s');$repo=new InsumoManutencaoRepository($this->pdo);
            if($mode==='state'){
                DadosInsumo::fields($input,['_versao','confirmar','acao','motivo']);$active=$input['acao']??null;if(!in_array($active,['ativar','desativar'],true))throw new InvalidArgumentException('Confirme a alteração de situação.');$active=$active==='ativar'?1:0;
                if((int)$old['ativo']===$active)throw new ConflitoEdicaoException('O insumo já está nesta situação.');
                if(!$active){$row=(new InsumoConsultaRepository($this->pdo))->detail($id);if(DecimalEstoque::scaled((string)$row['saldo'])!=='0'||$repo->pending($id))throw new InvalidArgumentException('Desativação bloqueada: o saldo deve ser zero e não pode haver ajuste pendente.');$reason=DadosInsumo::text($input,'motivo',255,true);}
                else{$category=(new CatalogoInsumoRepository($this->pdo,'categoria'))->find((int)$old['categoria_id']);$unit=(new CatalogoInsumoRepository($this->pdo,'unidade_medida'))->find((int)$old['unidade_medida_id']);if(!$category||!$category['ativo']||!$unit||!$unit['ativo'])throw new InvalidArgumentException('Reativação exige categoria e unidade ativas.');$reason=$old['motivo_desativacao'];}
                $repo->state($id,$active,$reason);$this->audit->domainChanged($actor,$id,$active?'INSUMO_REATIVADO':'INSUMO_DESATIVADO','insumo',['ativo'=>$old['ativo'],'motivo_desativacao'=>$old['motivo_desativacao']],['ativo'=>$active,'motivo_desativacao'=>$reason],$now);return ['id'=>$id,'changed'=>true,'warning'=>null];
            }
            $allowed=['_versao','confirmar','vigencia_parametros'];if($mode==='edit')$allowed=array_merge($allowed,['codigo','nome','descricao','categoria_id','unidade_medida_id','custo_unitario','vigencia_custo']);$allowed=array_merge($allowed,self::PARAMS);DadosInsumo::fields($input,$allowed);
            $new=$old;$changed=false;
            if($mode==='edit'){
                foreach(['codigo'=>30,'nome'=>150] as $field=>$max)if(array_key_exists($field,$input))$new[$field]=DadosInsumo::text($input,$field,$max,true);
                if(array_key_exists('descricao',$input)){$v=DadosInsumo::text($input,'descricao',500);$new['descricao']=$v===''?null:$v;}
                foreach(['categoria_id','unidade_medida_id'] as $field)if(array_key_exists($field,$input))$new[$field]=DadosInsumo::integer($input[$field],1,4294967295);
                if($s['movements']&&($new['codigo']!==$old['codigo']||(int)$new['unidade_medida_id']!==(int)$old['unidade_medida_id']))throw new InvalidArgumentException('Código e unidade são imutáveis após movimentação.');
                foreach(['categoria_id'=>'categoria','unidade_medida_id'=>'unidade_medida'] as $field=>$type){$parent=(new CatalogoInsumoRepository($this->pdo,$type))->find((int)$new[$field]);if(!$parent||(!$parent['ativo']&&(int)$new[$field]!== (int)$old[$field]))throw new InvalidArgumentException('Selecione categoria e unidade ativas existentes.');}
                if((int)$new['unidade_medida_id']!==(int)$old['unidade_medida_id']){
                    $unit=(new CatalogoInsumoRepository($this->pdo,'unidade_medida'))->find((int)$new['unidade_medida_id']);
                    foreach($s['params'] as $previous)if($previous['estoque_minimo']!==null)DadosInsumo::storedDecimal((string)$previous['estoque_minimo'],(int)$unit['casas_decimais']);
                }
                if($repo->duplicate($new['codigo'],$id))throw new InvalidArgumentException('Código já cadastrado.');
                foreach(['codigo','nome','descricao','categoria_id','unidade_medida_id'] as $f)if((string)$new[$f]!== (string)$old[$f])$changed=true;
                if($changed){$repo->update($id,$new);$this->audit->domainChanged($actor,$id,'INSUMO_EDITADO','insumo',array_intersect_key($old,array_flip(['codigo','nome','descricao','categoria_id','unidade_medida_id'])),array_intersect_key($new,array_flip(['codigo','nome','descricao','categoria_id','unidade_medida_id'])),$now);}
                if(array_key_exists('custo_unitario',$input)){
                    if(!$money)throw new DomainException('Acesso monetário negado.');$cost=DadosInsumo::decimal($input['custo_unitario']);$tail=$s['costs']?end($s['costs']):null;
                    if(!$tail||DecimalEstoque::scaled($cost)!==DecimalEstoque::scaled((string)$tail['custo_unitario'])){$date=$this->versionDate($input['vigencia_custo']??null,$s['costs']);$this->append($actor,$id,'insumo_custo',$s['costs'],['custo_unitario'=>$cost],$date,$now);$changed=true;}
                }
            }
            $patch=array_intersect_key($input,array_flip(self::PARAMS));$proposed=[];
            if($patch){
                if(!AutorizacaoService::allows($permissions,'configurar_reposicao'))throw new DomainException('Permissão de reposição necessária.');if(!$old['ativo'])throw new InvalidArgumentException('Configure parâmetros somente de insumo ativo.');
                $tail=$s['params']?end($s['params']):null;$data=[];foreach(self::PARAMS as $f)$data[$f]=$tail[$f]??null;$unit=(new CatalogoInsumoRepository($this->pdo,'unidade_medida'))->find((int)$new['unidade_medida_id']);
                foreach($patch as $f=>$raw){$v=DadosInsumo::text($input,$f,80);$data[$f]=$v===''?null:($f==='estoque_minimo'?DadosInsumo::decimal($v,(int)$unit['casas_decimais']):DadosInsumo::integer($v,$f==='dias_seguranca'?0:1,65535));}
                $different=!$tail;foreach(self::PARAMS as $f)if((string)$data[$f]!== (string)($tail[$f]??null))$different=true;
                if($different){$date=$this->versionDate($input['vigencia_parametros']??null,$s['params']);$this->append($actor,$id,'insumo_parametro_reposicao',$s['params'],$data,$date,$now);$changed=true;$proposed[$id]=$data;}
            }
            $row=(new InsumoConsultaRepository($this->pdo))->detail($id);$context=(new InsumoConsultaService($this->pdo,$this->policy))->enrich([$row],false,$now,$proposed)[$id];
            $warning=$context['situacao']['incoerencia']?'Com a base atual, o estoque mínimo supera o ponto de pedido.':null;
            return ['id'=>$id,'changed'=>$changed,'warning'=>$warning];
        });
    }
}
