<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\ConsumoRepository;
use PDO;

final class ParametroConsumoService extends ServicoM2
{
    private ConsumoRepository $repo;
    public function __construct(PDO $pdo,array $policy){parent::__construct($pdo,$policy);$this->repo=new ConsumoRepository($pdo);$this->repo->assertSchema();}
    public function form(int $actor,int $item,string $key): array
    {
        return $this->atomic($actor,'configurar_parametros_consumo',function()use($actor,$item,$key):array{$i=$this->repo->item($item);$history=$this->repo->parameters($item);return ['item'=>$i,'history'=>$history,'version'=>$this->version($actor,$key,['RF033',$item,$history])];});
    }
    public function save(int $actor,int $item,array $in,string $key): int
    {
        return $this->atomic($actor,'configurar_parametros_consumo',function()use($actor,$item,$in,$key):array{
            DadosInsumo::fields($in,['_versao','modelo','fator','unidade_fator','base_quantidade_fixa','vigencia_inicio','motivo_alteracao','faixas','confirmar']);$this->repo->item($item);$history=$this->repo->parameters($item);$this->checkVersion($actor,$key,['RF033',$item,$history],$in);
            if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme a nova versão.');$model=DadosInventario::choice($in['modelo']??null,['A','B','C','D']);$date=DadosConsumo::date($in['vigencia_inicio']??null);$reason=DadosInventario::note($in,'motivo_alteracao',1000,true);$unit=DadosInsumo::text($in,'unidade_fator',40,true);
            $last=$history?end($history):null;if($last&&$date<=$last['vigencia_inicio'])throw new \InvalidArgumentException('Nova vigência deve suceder a última versão. Alteração retroativa exige revisão própria.');
            $factor=$model==='C'?null:DadosConsumo::number($in['fator']??null,6,9);$base=$model==='D'?DadosInventario::choice($in['base_quantidade_fixa']??null,['LOTE']):null;$ranges=[];
            if($model==='C'){
                if(!is_array($in['faixas']??null)||count($in['faixas'])>100)throw new \InvalidArgumentException('Informe até100 faixas.');$previous=null;
                foreach($in['faixas'] as $r){if(!is_array($r))throw new \InvalidArgumentException('Faixa inválida.');DadosInsumo::fields($r,['min','max','fator']);if(($r['min']??'')===''&&($r['max']??'')===''&&($r['fator']??'')==='')continue;
                    $min=DadosConsumo::number($r['min']??null,3,5);$max=($r['max']??'')===''?null:DadosConsumo::number($r['max'],3,5);
                    if($max!==null&&DecimalEstoque::cmp(DecimalConsumo::scaled($max),DecimalConsumo::scaled($min))<=0)throw new \InvalidArgumentException('Limite superior deve superar o inferior.');
                    if($ranges){
                        if($previous===null)throw new \InvalidArgumentException('A faixa sem limite superior deve ser a última.');
                        $relation=DecimalEstoque::cmp(DecimalConsumo::scaled($previous),DecimalConsumo::scaled($min));
                        if($relation<0)throw new \InvalidArgumentException('Há uma lacuna entre as faixas. O máximo exclusivo da anterior deve ser igual ao mínimo da próxima.');
                        if($relation>0)throw new \InvalidArgumentException('As faixas estão sobrepostas ou fora de ordem. O máximo exclusivo da anterior deve ser igual ao mínimo da próxima.');
                    }
                    $ranges[]=['peso_medio_min'=>$min,'peso_medio_max'=>$max,'fator'=>DadosConsumo::number($r['fator']??null,6,9)];$previous=$max;
                }if(!$ranges)throw new \InvalidArgumentException('Informe ao menos uma faixa.');
            }
            $models=$this->repo->rows('SELECT id FROM modelo_consumo WHERE codigo=? AND ativo=1',[$model]);if(!$models)throw new \InvalidArgumentException('Modelo indisponível no catálogo.');
            if($last&&($last['vigencia_fim']===null||$last['vigencia_fim']>=$date))$this->repo->execute('UPDATE parametro_consumo SET vigencia_fim=? WHERE id=?',[(new \DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d'),$last['id']]);
            $id=$this->repo->insert('parametro_consumo',['insumo_id'=>$item,'modelo_consumo_id'=>$models[0]['id'],'fator'=>$factor,'unidade_fator'=>$unit,'base_quantidade_fixa'=>$base,'vigencia_inicio'=>$date,'vigencia_fim'=>null,'motivo_alteracao'=>$reason,'criado_por_id'=>$actor,'criado_em'=>gmdate('Y-m-d H:i:s')]);
            foreach($ranges as $range)$this->repo->insert('parametro_consumo_faixa',['parametro_consumo_id'=>$id]+$range);
            $this->audit->domainChanged($actor,$id,'PARAMETRO_CONSUMO_CRIADO','parametro_consumo',null,['insumo_id'=>$item,'modelo'=>$model,'fator'=>$factor,'unidade_fator'=>$unit,'vigencia_inicio'=>$date,'motivo_alteracao'=>$reason],gmdate('Y-m-d H:i:s'));return ['id'=>$id];
        })['id'];
    }
    public function history(int $actor,int $item): array
    {
        return $this->atomic($actor,'consultar_consumo',function(array $p)use($item):array{
            if(!AutorizacaoService::allows($p,'configurar_parametros_consumo')&&!AutorizacaoService::allows($p,'consultar_trilha_auditoria','PARAMETROS'))throw new \DomainException('Consulta de histórico de parâmetros não autorizada.');
            $history=[];foreach($this->repo->parameters($item) as $row){$row=$this->repo->parameter((int)$row['id']);$row['calculos']=$this->repo->rows('SELECT id,registro_producao_id,versao FROM calculo_consumo WHERE parametro_consumo_id=? ORDER BY id',[$row['id']]);$history[]=$row;}
            return ['item'=>$this->repo->item($item,false),'history'=>$history];
        });
    }
}
