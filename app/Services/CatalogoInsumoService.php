<?php
declare(strict_types=1);
namespace Cogran\Services;

use Cogran\Repositories\CatalogoInsumoRepository;
use InvalidArgumentException;

final class CatalogoInsumoService extends ServicoM2
{
    private function repo(string $type): CatalogoInsumoRepository{return new CatalogoInsumoRepository($this->pdo,$type);}
    private function state(string $type,?array $row): array{return [$type,$row];}
    public function listing(int $actor,string $type,array $input): array
    {
        return $this->atomic($actor,'gerenciar_categorias_unidades',function()use($type,$input):array{
            return $this->repo($type)->page(DadosInsumo::text($input,'q',120),DadosInsumo::integer($input['pagina']??'1',1,1000000));
        });
    }
    public function form(int $actor,string $type,?int $id,string $key): array
    {
        return $this->atomic($actor,'gerenciar_categorias_unidades',function()use($actor,$type,$id,$key):array{
            $row=$id===null?null:$this->repo($type)->find($id);
            if($id!==null&&!$row)throw new \OutOfBoundsException('Registro não encontrado.');
            return ['values'=>$row??[],'version'=>$this->version($actor,$key,$this->state($type,$row))];
        });
    }
    public function save(int $actor,string $type,?int $id,array $input,string $key,bool $deactivate=false): array
    {
        return $this->atomic($actor,'gerenciar_categorias_unidades',function()use($actor,$type,$id,$input,$key,$deactivate):array{
            $repo=$this->repo($type);$old=$id===null?null:$repo->find($id);
            if($id!==null&&!$old)throw new \OutOfBoundsException('Registro não encontrado.');
            $this->checkVersion($actor,$key,$this->state($type,$old),$input);
            if(($input['confirmar']??null)!=='1')throw new InvalidArgumentException('Confirme a operação.');
            if($deactivate){
                DadosInsumo::fields($input,['_versao','confirmar']);
                if($type!=='categoria'||!$old)throw new InvalidArgumentException('Operação não disponível.');
                if(!(int)$old['ativo'])throw new ConflitoEdicaoException('A categoria já está inativa.');
                if($repo->hasItems($id,true))throw new InvalidArgumentException('Reclassifique os insumos ativos antes de inativar a categoria.');
                $repo->deactivate($id);$action='CATEGORIA_INATIVADA';
            }else{
                DadosInsumo::fields($input,$type==='categoria'?['_versao','confirmar','nome','descricao']:['_versao','confirmar','nome','sigla','casas_decimais']);
                $data=['nome'=>DadosInsumo::text($input,'nome',$type==='categoria'?80:60,true)];
                if($type==='categoria'){$description=DadosInsumo::text($input,'descricao',255);$data['descricao']=$description===''?null:$description;}
                else{$data['sigla']=DadosInsumo::text($input,'sigla',10,true);$data['casas_decimais']=DadosInsumo::integer($input['casas_decimais']??null,0,4);}
                if($repo->duplicate($data[$type==='categoria'?'nome':'sigla'],$id??0))throw new InvalidArgumentException('Já existe um registro com esse nome ou sigla.');
                if($old&&$type==='unidade_medida'){
                    if($old['sigla']!==$data['sigla']&&$repo->hasItems($id))throw new InvalidArgumentException('A sigla de uma unidade vinculada a insumos deve ser preservada.');
                    if($data['casas_decimais']<(int)$old['casas_decimais']&&$repo->hasMovements($id))throw new InvalidArgumentException('Não reduza a precisão de unidade com movimentações.');
                }
                $id=$repo->save($id,$data);$action=($type==='categoria'?'CATEGORIA_':'UNIDADE_').($old?'EDITADA':'CRIADA');
            }
            $after=$repo->find($id);
            if($old!==$after)$this->audit->domainChanged($actor,$id,$action,$type,$old,$after,gmdate('Y-m-d H:i:s'));
            return ['id'=>$id];
        });
    }
}
