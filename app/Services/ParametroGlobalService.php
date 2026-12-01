<?php
declare(strict_types=1);
namespace Cogran\Services;
use Cogran\Repositories\{ParametroGlobalRepository,UsuarioRepository,SessaoRepository};

final class ParametroGlobalService extends ServicoM2
{
    public function allowed(int $actor,array $p): bool
    {
        $u=(new UsuarioRepository($this->pdo))->byId($actor);return $u&&$u['cargo_nome']==='Administrador'&&AutorizacaoService::allows($p,'gerenciar_usuarios')&&AutorizacaoService::allows($p,'gerenciar_cargos_permissoes');
    }
    private function manage(int $actor,callable $op): array
    {
        return $this->atomic($actor,'gerenciar_cargos_permissoes',function(array $p)use($actor,$op):array{if(!$this->allowed($actor,$p))throw new \DomainException('Somente a administração autorizada pode gerenciar parâmetros globais.');return $op(new ParametroGlobalRepository($this->pdo));});
    }
    public function listing(int $actor): array
    {
        return $this->manage($actor,function():array{$rows=(new ParametroGlobalRepository($this->pdo))->active(gmdate('Y-m-d H:i:s'));ParametroGlobalRuntime::values($this->pdo);return ['catalog'=>ParametroGlobalCatalogo::all(),'current'=>array_column($rows,null,'chave'),'sessionReady'=>(new SessaoRepository($this->pdo))->snapshotReady()];});
    }
    public function form(int $actor,string $name,string $key,int $page=1): array
    {
        return $this->manage($actor,function(ParametroGlobalRepository $r)use($actor,$name,$key,$page):array{$d=ParametroGlobalCatalogo::definition($name);$old=$r->latest($name);return ['name'=>$name,'definition'=>$d,'current'=>$old,'canEdit'=>$name!=='inatividade_segundos'||(new SessaoRepository($this->pdo))->snapshotReady(),'version'=>$this->version($actor,$key,[$name,$old])]+$r->history($name,$page);});
    }
    public function save(int $actor,string $name,array $in,string $key): array
    {
        DadosInsumo::fields($in,['_versao','valor','motivo','confirmar']);return $this->manage($actor,function(ParametroGlobalRepository $r)use($actor,$name,$in,$key):array{
            if($name==='inatividade_segundos'&&!(new SessaoRepository($this->pdo))->snapshotReady())throw new \RuntimeException('A alteração do prazo de sessão depende da atualização de segurança preparada para implantação. As sessões atuais permanecem protegidas.',503);
            $old=$r->latest($name);$this->checkVersion($actor,$key,[$name,$old],$in);if(($in['confirmar']??null)!=='1')throw new \InvalidArgumentException('Confirme a alteração e sua aplicação às próximas operações.');
            $value=ParametroGlobalCatalogo::value($name,$in['valor']??null);$reason=DadosInsumo::text($in,'motivo',255,true);if($name==='inatividade_segundos'&&(int)$value>$this->policy['duracao_maxima_segundos'])throw new \InvalidArgumentException('A inatividade não pode exceder a duração máxima da sessão.');
            ParametroGlobalRuntime::values($this->pdo);$now=gmdate('Y-m-d H:i:s');if($old!==null&&($old['vigencia_fim']!==null||$old['vigencia_inicio']>$now))throw new \RuntimeException('Histórico com vigência externa: solicite análise antes de alterar.',503);
            if($old!==null&&$old['valor']===$value)return ['id'=>(int)$old['id'],'changed'=>false];if($old!==null&&$old['vigencia_inicio']>=$now)throw new ConflitoEdicaoException('A última alteração ocorreu neste segundo. Reabra a configuração antes de continuar.');
            $id=$r->save($name,$value,$reason,$actor,$now,$old);$this->audit->domainChanged($actor,$id,'PARAMETRO_GLOBAL_ALTERADO','parametro_global',$old===null?null:['id'=>(int)$old['id'],'chave'=>$name,'valor'=>$old['valor'],'vigencia_inicio'=>$old['vigencia_inicio']],['chave'=>$name,'valor'=>$value,'vigencia_inicio'=>$now,'motivo'=>$reason,'politica'=>'m9-tecnica-v1','validacao_pcp'=>'PENDENTE'],$now);return ['id'=>$id,'changed'=>true];
        });
    }
}
