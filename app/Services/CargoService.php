<?php
declare(strict_types=1);
namespace Cogran\Services;

use Cogran\Repositories\{CargoRepository,CargoPermissaoRepository,UsuarioRepository,GestaoCargoRepository,AuditoriaRepository};
use PDO;
use PDOException;
use Throwable;
use DomainException;
use InvalidArgumentException;

final class CargoService
{
    private GestaoCargoRepository $roles;
    public function __construct(private PDO $pdo, private array $policy) {$this->roles=new GestaoCargoRepository($pdo);}

    /** Escopos já representados na matriz 4.7.1/seeds; D09 não é resolvida aqui. */
    public static function scopes(string $code): array
    {
        $restricted=[
            'visualizar_dashboard'=>['REDUZIDO','CONSUMO'],
            'consultar_historico_movimentacoes'=>['PROPRIAS'],
            'consultar_trilha_auditoria'=>['PARAMETROS'],
            'consultar_divergencias'=>['CONSUMO'],'consultar_consumo'=>['CONSUMO'],
            'exportar_dados'=>['CONSUMO'],'visualizar_relatorios'=>['CONSUMO']
        ];
        return array_merge(['IRRESTRITO'],$restricted[$code]??[]);
    }

    public static function segregationWarning(array $permissions): bool
    {
        return array_key_exists('solicitar_ajuste',$permissions)&&array_key_exists('aprovar_ajuste',$permissions);
    }

    private function atomic(int $actorId, callable $operation): array
    {
        $this->pdo->beginTransaction();
        try{
            $admin=(new CargoRepository($this->pdo))->lockAdministrator();
            $actor=(new UsuarioRepository($this->pdo))->byId($actorId);
            $permissions=(new CargoPermissaoRepository($this->pdo))->forUser($actorId);
            if(!$actor || !$actor['ativo'] || !$actor['cargo_ativo'] || $actor['troca_senha_obrigatoria']
                || ($actor['bloqueado_ate']!==null&&strtotime($actor['bloqueado_ate'].' UTC')>time())
                || !AutorizacaoService::allows($permissions,'gerenciar_cargos_permissoes'))throw new DomainException('Acesso negado.');
            $result=$operation($actor,$permissions,$admin);$this->pdo->commit();return $result;
        }catch(Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if($e instanceof DomainException)(new AutenticacaoService($this->pdo,$this->policy))->denied($actorId,'gerenciar_cargos_permissoes');
            if($e instanceof PDOException&&in_array((int)($e->errorInfo[1]??0),[1062,19],true))throw new InvalidArgumentException('Nome de cargo já cadastrado ou configuração em conflito.');
            throw $e;
        }
    }

    private function assignable(array $operator, array $selected): bool
    {
        foreach($selected as $code=>$scope)if(!AutorizacaoService::allows($operator,$code,$scope))return false;
        return true;
    }

    private function target(int $id, array $permissions): array
    {
        $row=$this->roles->snapshot($id);
        if(!$row)throw new \OutOfBoundsException('Cargo não encontrado.');
        if(!$this->assignable($permissions,$row['permissoes']))throw new DomainException('O cargo excede seus privilégios.');
        return $row;
    }

    private function text(array $input,string $key,int $max,bool $required=false): string
    {
        $value=$input[$key]??'';
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$value))throw new InvalidArgumentException('Texto inválido.');
        $value=trim($value);
        if(($required&&$value==='')||mb_strlen($value,'UTF-8')>$max)throw new InvalidArgumentException('Confira os campos obrigatórios e seus limites.');
        return $value;
    }

    private function version(int $actorId, ?array $row, string $key, string $mode): string
    {
        if($key==='')throw new \RuntimeException('Sessão indisponível.');
        return hash_hmac('sha256',json_encode(['RF006',$mode,$actorId,$row],JSON_THROW_ON_ERROR),$key);
    }

    public function listing(int $actorId,array $input): array
    {
        return $this->atomic($actorId,function(array $actor,array $permissions,int $admin)use($input):array{
            $page=$input['pagina']??'1';
            if(!is_string($page)||!ctype_digit($page)||strlen($page)>7||(int)$page<1)throw new InvalidArgumentException('Página inválida.');
            $data=$this->roles->page($this->text($input,'q',60),(int)$page);
            foreach($data['items'] as &$row){
                $snapshot=$this->roles->snapshot((int)$row['id']);
                $row['canEdit']=$this->assignable($permissions,$snapshot['permissoes']);
                $row['canDeactivate']=$row['canEdit']&&$row['ativo']&&(int)$row['usuarios_ativos']===0&&(int)$row['id']!==$admin&&(int)$row['id']!==(int)$actor['cargo_id'];
            }unset($row);return $data;
        });
    }

    public function form(int $actorId, ?int $id, string $mode, string $key): array
    {
        if(!in_array($mode,['novo','editar','clonar','inativar'],true))throw new InvalidArgumentException('Ação inválida.');
        return $this->atomic($actorId,function(array $actor,array $permissions,int $admin)use($actorId,$id,$mode,$key):array{
            $old=$id===null?null:$this->target($id,$permissions);
            if(($mode==='novo')!==($id===null))throw new InvalidArgumentException('Identificador inválido.');
            if($mode==='inativar')$this->checkDeactivation($old,$actor,$admin);
            $values=$old??['nome'=>'','descricao'=>'','ativo'=>1,'permissoes'=>[]];
            if($mode==='clonar'){$values['nome']='';$values['ativo']=1;}
            $catalog=$this->roles->catalog();
            foreach($catalog as &$p){$p['escopos']=array_values(array_filter(self::scopes($p['codigo']),static fn($s)=>AutorizacaoService::allows($permissions,$p['codigo'],$s==='IRRESTRITO'?null:$s)));}unset($p);
            return ['values'=>$values,'catalog'=>$catalog,'mode'=>$mode,'targetId'=>$id,
                'version'=>$this->version($actorId,$old,$key,$mode),'warning'=>self::segregationWarning($values['permissoes'])];
        });
    }

    private function checkDeactivation(array $old,array $actor,int $admin): void
    {
        if((int)$old['id']===$admin||(int)$old['id']===(int)$actor['cargo_id'])throw new DomainException('Cargo administrativo protegido.');
        if($this->roles->activeUsersForUpdate((int)$old['id'])>0)throw new DomainException('Reatribua previamente os usuários ativos deste cargo.');
    }

    public function save(int $actorId, ?int $id, string $mode, array $input, string $key): array
    {
        if(!in_array($mode,['novo','editar','clonar','inativar'],true)||(($mode==='novo')!==($id===null)))throw new InvalidArgumentException('Ação inválida.');
        return $this->atomic($actorId,function(array $actor,array $permissions,int $admin)use($actorId,$id,$mode,$input,$key):array{
            $old=$id===null?null:$this->target($id,$permissions);
            if(!is_string($input['_versao']??null)||!hash_equals($this->version($actorId,$old,$key,$mode),$input['_versao']))throw new ConflitoEdicaoException('A configuração mudou ou o formulário expirou. Reabra antes de salvar.');
            $allowed=$mode==='inativar'?['_versao','confirmar']:['_versao','confirmar','nome','descricao','ativo','permissoes'];
            if(array_diff(array_keys($input),$allowed)||($input['confirmar']??null)!=='1')throw new InvalidArgumentException('Confira os campos e confirme a operação.');
            $catalog=$this->roles->catalog();
            if($mode==='inativar'){
                $this->checkDeactivation($old,$actor,$admin);
                if(!(int)$old['ativo'])throw new ConflitoEdicaoException('O cargo já está inativo.');
                $data=$old;$data['ativo']=0;
            }else{
                $data=['nome'=>$this->text($input,'nome',60,true),'descricao'=>$this->text($input,'descricao',255),'ativo'=>0,'permissoes'=>[]];
                if(!in_array($input['ativo']??null,['0','1'],true))throw new InvalidArgumentException('Situação inválida.');
                $data['ativo']=(int)$input['ativo'];$selected=$input['permissoes']??[];
                if(!is_array($selected)||count($selected)>count($catalog))throw new InvalidArgumentException('Seleção de permissões inválida.');
                $byId=[];foreach($catalog as $p)$byId[(string)$p['id']]=$p;
                foreach($selected as $pid=>$scope){
                    if(!isset($byId[(string)$pid])||!is_string($scope))throw new InvalidArgumentException('Permissão inexistente ou seleção inválida.');
                    $code=$byId[(string)$pid]['codigo'];
                    if($scope==='NEGADA')continue;
                    if(!in_array($scope,self::scopes($code),true))throw new InvalidArgumentException('Escopo inválido para esta permissão.');
                    $data['permissoes'][$code]=$scope==='IRRESTRITO'?null:$scope;
                }
                ksort($data['permissoes']);
                if(!$this->assignable($permissions,$data['permissoes']))throw new DomainException('Concessão superior aos privilégios do operador.');
                if($mode==='editar'&&!$data['ativo'])$this->checkDeactivation($old,$actor,$admin);
                if($this->roles->nameExists($data['nome'],$mode==='editar'?(int)$id:0))throw new InvalidArgumentException('Nome de cargo já cadastrado.');
                if($mode==='editar'&&(int)$id===$admin&&($data['nome']!==$old['nome']||!$data['ativo']
                    ||!AutorizacaoService::allows($data['permissoes'],'gerenciar_usuarios')||!AutorizacaoService::allows($data['permissoes'],'gerenciar_cargos_permissoes')))throw new DomainException('Administrador deve manter nome, estado e permissões de gestão.');
                if($mode==='editar'&&(int)$id===(int)$actor['cargo_id']){
                    foreach(['gerenciar_cargos_permissoes','gerenciar_usuarios'] as $code)
                        if(AutorizacaoService::allows($permissions,$code)&&!AutorizacaoService::allows($data['permissoes'],$code))throw new DomainException('Não remova seu próprio acesso administrativo.');
                }
            }
            $before=$mode==='editar'||$mode==='inativar'?$old:[];
            $comparable=$old; if($comparable!==null){unset($comparable['id']);$comparable['ativo']=(int)$comparable['ativo'];$comparable['descricao']=$comparable['descricao']??'';}
            $toCompare=$data;unset($toCompare['id']);
            if($mode==='editar'&&$comparable===$toCompare)return ['changed'=>false,'id'=>$id,'warning'=>self::segregationWarning($data['permissoes'])];
            $saved=$this->roles->save(in_array($mode,['editar','inativar'],true)?$id:null,$data,$catalog);
            $after=$this->roles->snapshot($saved);
            if($mode==='clonar')$after['origem_cargo_id']=$id;
            $action=$mode==='novo'?'CARGO_CRIADO':($mode==='clonar'?'CARGO_CLONADO':($mode==='inativar'||($old['ativo']&&!$data['ativo'])?'CARGO_INATIVADO':(!$old['ativo']&&$data['ativo']?'CARGO_REATIVADO':'CARGO_EDITADO')));
            (new AuditoriaRepository($this->pdo))->cargoChanged($actorId,$saved,$action,$before,$after,gmdate('Y-m-d H:i:s'));
            return ['changed'=>true,'id'=>$saved,'warning'=>self::segregationWarning($data['permissoes'])];
        });
    }
}
