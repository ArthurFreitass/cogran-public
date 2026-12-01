<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{HistoricoMovimentacaoRepository,InsumoConsultaRepository};
final class HistoricoMovimentacaoService extends ServicoM2
{
    private function filters(array $input,?int $only): array
    {
        $f=['insumo_id'=>null,'categoria_id'=>null,'usuario_id'=>$only,'tipo'=>null,'origem'=>null,'situacao'=>null,'inicio'=>null,'fim'=>null,'documento'=>DadosInsumo::text($input,'documento',60),'pagina'=>DadosInsumo::integer($input['pagina']??'1',1,1000000)];
        foreach(['insumo_id','categoria_id','usuario_id'] as $id)if(($input[$id]??'')!==''&&($id!=='usuario_id'||$only===null))$f[$id]=DadosInsumo::integer($input[$id],1,4294967295);
        foreach(['tipo'=>['ENTRADA','SAIDA','PERDA','DEVOLUCAO','CONSUMO','AJUSTE'],'origem'=>['MANUAL','CALCULO','IMPORTACAO','AJUSTE'],'situacao'=>['CONFIRMADA','ESTORNADA']] as $key=>$allowed){
            if(($input[$key]??'')!==''){if(!is_string($input[$key])||!in_array($input[$key],$allowed,true))throw new \InvalidArgumentException('Filtro inválido.');$f[$key]=$input[$key];}
        }
        foreach(['data_inicio'=>'inicio','data_fim'=>'fim'] as $key=>$column)if(($input[$key]??'')!==''){
            $raw=DadosInsumo::text($input,$key,10,true);$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$raw,new \DateTimeZone('America/Sao_Paulo'));
            if(!$d||$d->format('Y-m-d')!==$raw)throw new \InvalidArgumentException('Período inválido.');
            if($column==='fim')$d=$d->modify('+1 day');
            $f[$column]=$d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        if($f['inicio']!==null&&$f['fim']!==null&&$f['inicio']>=$f['fim'])throw new \InvalidArgumentException('Período invertido.');
        return $f;
    }
    public function search(int $actor,array $input): array
    {
        return $this->atomic($actor,'consultar_historico_movimentacoes',function(array $rights)use($actor,$input):array{
            $only=$rights['consultar_historico_movimentacoes']==='PROPRIAS'?$actor:null;
            $f=$this->filters($input,$only);$money=AutorizacaoService::allows($rights,'visualizar_valores_monetarios');
            return (new HistoricoMovimentacaoRepository($this->pdo))->search($f,$money)+['filters'=>$f,'money'=>$money,'onlyActor'=>$only,'input'=>$input];
        },'PROPRIAS');
    }
    public function detail(int $actor,int $id): array
    {
        return $this->atomic($actor,'consultar_historico_movimentacoes',function(array $rights)use($actor,$id):array{
            $only=$rights['consultar_historico_movimentacoes']==='PROPRIAS'?$actor:null;$money=AutorizacaoService::allows($rights,'visualizar_valores_monetarios');$repo=new HistoricoMovimentacaoRepository($this->pdo);
            $row=$repo->detail($id,$only,$money);if(!$row)throw new \OutOfBoundsException('Movimentação não encontrada no seu escopo.');
            $origin=$row['movimentacao_referencia_id']===null?null:$repo->detail((int)$row['movimentacao_referencia_id'],$only,false);
            $item=(new InsumoConsultaRepository($this->pdo))->detail((int)$row['insumo_id']);
            $stock=(new InsumoConsultaService($this->pdo,$this->policy))->enrich([$item],false,gmdate('Y-m-d H:i:s'))[(int)$row['insumo_id']];
            return ['movement'=>$row,'money'=>$money,'related'=>$repo->related($id,$only),'origin'=>$origin,'production'=>$repo->production($row['calculo_consumo_id']===null?null:(int)$row['calculo_consumo_id']),'inventory'=>$repo->inventory($row['solicitacao_ajuste_id']===null?null:(int)$row['solicitacao_ajuste_id']),'stock'=>$stock,'rights'=>$rights];
        },'PROPRIAS');
    }
}
