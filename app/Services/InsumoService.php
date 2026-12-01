<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{InsumoRepository,CatalogoInsumoRepository};
use InvalidArgumentException;

final class InsumoService extends ServicoM2
{
    public function form(int $actor,string $key): array
    {
        return $this->atomic($actor,'gerenciar_insumos',function(array $permissions)use($actor,$key):array{
            return ['categories'=>(new CatalogoInsumoRepository($this->pdo,'categoria'))->active(),'units'=>(new CatalogoInsumoRepository($this->pdo,'unidade_medida'))->active(),
                'version'=>$this->version($actor,$key,['RF008']),'canInitial'=>AutorizacaoService::allows($permissions,'registrar_entradas')];
        });
    }
    public function listing(int $actor,array $input): array
    {
        return $this->atomic($actor,'gerenciar_insumos',function()use($input):array{return (new InsumoRepository($this->pdo))->page(DadosInsumo::integer($input['pagina']??'1',1,1000000));});
    }
    private function similar(string $name,array $names): bool
    {
        // Heurística provisória, não um bloqueio definitivo nem regra oficial D01.
        $normalize=static function(string $s):string{$s=mb_strtolower($s,'UTF-8');$ascii=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s);return preg_replace('/[^a-z0-9]/','',$ascii===false?$s:strtolower($ascii));};
        $a=$normalize($name);
        foreach($names as $row){$b=$normalize($row['nome']);if($a===$b)return true;if(strlen($a)>=3&&strlen($b)>=3&&levenshtein($a,$b)<=max(1,(int)floor(max(strlen($a),strlen($b))*.15)))return true;}
        return false;
    }
    public function create(int $actor,array $input,string $key): array
    {
        return $this->atomic($actor,'gerenciar_insumos',function(array $permissions)use($actor,$input,$key):array{
            DadosInsumo::fields($input,['_versao','confirmar','confirmar_semelhante','codigo','nome','descricao','categoria_id','unidade_medida_id','custo_unitario','estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias','saldo_inicial']);
            $this->checkVersion($actor,$key,['RF008'],$input);
            if(($input['confirmar']??null)!=='1')throw new InvalidArgumentException('Confirme o cadastro.');
            $description=DadosInsumo::text($input,'descricao',500);
            $d=['codigo'=>DadosInsumo::text($input,'codigo',30,true),'nome'=>DadosInsumo::text($input,'nome',150,true),'descricao'=>$description===''?null:$description,'categoria_id'=>DadosInsumo::integer($input['categoria_id']??null,1,4294967295),'unidade_medida_id'=>DadosInsumo::integer($input['unidade_medida_id']??null,1,4294967295)];
            $category=(new CatalogoInsumoRepository($this->pdo,'categoria'))->find($d['categoria_id']);$unit=(new CatalogoInsumoRepository($this->pdo,'unidade_medida'))->find($d['unidade_medida_id']);
            if(!$category||!$category['ativo'])throw new InvalidArgumentException('Selecione uma categoria ativa existente.');
            if(!$unit||!$unit['ativo'])throw new InvalidArgumentException('Selecione uma unidade ativa existente.');
            $repo=new InsumoRepository($this->pdo);if($repo->codeExists($d['codigo']))throw new InvalidArgumentException('O código já está cadastrado.');
            $cost=DadosInsumo::decimal($input['custo_unitario']??null);
            $raw=DadosInsumo::text($input,'saldo_inicial',80);$raw=$raw===''?'0':$raw;$quantity=DadosInsumo::decimal($raw,(int)$unit['casas_decimais']);
            if($quantity!=='0.0000'&&!AutorizacaoService::allows($permissions,'registrar_entradas'))throw new \DomainException('Saldo inicial exige permissão irrestrita para registrar entradas.');
            $params=['estoque_minimo'=>null,'dias_seguranca'=>null,'prazo_reposicao_dias'=>null,'janela_analise_dias'=>null];
            foreach($params as $f=>$unused){$v=DadosInsumo::text($input,$f,80);if($v!=='')$params[$f]=$f==='estoque_minimo'?DadosInsumo::decimal($v,(int)$unit['casas_decimais']):DadosInsumo::integer($v,$f==='dias_seguranca'?0:1,65535);}
            $near=$this->similar($d['nome'],$repo->names());
            if($near&&($input['confirmar_semelhante']??null)!=='1')throw new InvalidArgumentException('Há um insumo com nome semelhante. Confira o catálogo e confirme explicitamente o nome semelhante para continuar.');
            $now=gmdate('Y-m-d H:i:s');$date=substr($now,0,10);$id=$repo->create($d,$now);
            $this->audit->domainChanged($actor,$id,'INSUMO_CRIADO','insumo',null,$d+['ativo'=>1,'criado_em'=>$now,'nome_semelhante_confirmado'=>$near],$now);
            $costId=$repo->cost($id,$cost,$actor,$date);$this->audit->domainChanged($actor,$costId,'CUSTO_INICIAL_CRIADO','insumo_custo',null,['insumo_id'=>$id,'custo_unitario'=>$cost,'vigencia_inicio'=>$date,'vigencia_fim'=>null],$now);
            if(array_filter($params,static fn($v)=>$v!==null)!==[]){$paramId=$repo->parameters($id,$params,$actor,$date);$this->audit->domainChanged($actor,$paramId,'PARAMETROS_INICIAIS_CRIADOS','insumo_parametro_reposicao',null,['insumo_id'=>$id,'vigencia_inicio'=>$date]+$params,$now);}
            $movement=$quantity==='0.0000'?null:(new EntradaInicialService($this->pdo))->register($id,$actor,$raw,$cost,(int)$unit['casas_decimais'],$now);
            return ['id'=>$id,'movement'=>$movement];
        });
    }
}
