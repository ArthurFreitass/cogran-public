<?php
declare(strict_types=1);
namespace Cogran\Services;

use Cogran\Repositories\{UsuarioRepository,CargoRepository,CargoPermissaoRepository,AuditoriaRepository,SessaoRepository};
use PDO;
use PDOException;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class UsuarioService
{
    private UsuarioRepository $users;
    private CargoRepository $roles;
    private AuditoriaRepository $audit;
    private array $basePolicy;

    public function __construct(private PDO $pdo, private array $policy)
    {
        $this->basePolicy=$policy;$this->users=new UsuarioRepository($pdo);$this->roles=new CargoRepository($pdo);$this->audit=new AuditoriaRepository($pdo);
    }

    /** AUT06/AUT07: revalidar ator, cargo e escopo na própria transação. */
    private function authorized(int $actorId, callable $operation, bool $editing=false): array
    {
        $this->pdo->beginTransaction();
        try {
            // RF004 serializa mudanças de cargo antes de bloquear usuários.
            if($editing)$this->roles->lockAdministrator();
            $this->policy=ParametroGlobalRuntime::auth($this->pdo,$this->basePolicy);
            $actor=$this->users->byId($actorId);
            $permissions=(new CargoPermissaoRepository($this->pdo))->forUser($actorId);
            if(!$actor || !$actor['ativo'] || !$actor['cargo_ativo'] || $actor['troca_senha_obrigatoria']
                || ($actor['bloqueado_ate']!==null && strtotime($actor['bloqueado_ate'].' UTC')>time())
                || !AutorizacaoService::allows($permissions,'gerenciar_usuarios')) throw new DomainException('Acesso negado.');
            $result=$operation($permissions);$this->pdo->commit();return $result;
        } catch(Throwable $e) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if($e instanceof DomainException) (new AutenticacaoService($this->pdo,$this->policy))->denied($actorId,'gerenciar_usuarios');
            throw $e;
        }
    }

    private function assignable(array $actorPermissions, int $roleId): bool
    {
        foreach($this->roles->permissions($roleId) as $code=>$scope) {
            if(!AutorizacaoService::allows($actorPermissions,$code,$scope))return false;
        }
        return true;
    }

    private function options(array $permissions): array
    {
        return array_values(array_filter($this->roles->all(),function(array $role)use($permissions):bool{
            return (bool)$role['ativo'] && $this->assignable($permissions,(int)$role['id']);
        }));
    }

    private function text(array $data, string $key, int $limit, bool $required = false): string
    {
        $v=$data[$key]??'';
        if(!is_string($v) || !mb_check_encoding($v,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/',$v))throw new InvalidArgumentException('Informe dados de identificação válidos.');
        $v=trim($v);
        if(($required && $v==='') || mb_strlen($v,'UTF-8')>$limit)throw new InvalidArgumentException('Confira os campos obrigatórios e seus limites de tamanho.');
        return $v;
    }

    private function id($value): int
    {
        if(!is_string($value) || !ctype_digit($value) || strlen($value)>10 || (int)$value<1 || (int)$value>4294967295)throw new InvalidArgumentException('Selecione um cargo válido.');
        return (int)$value;
    }

    public function listing(int $actorId, array $input): array
    {
        return $this->authorized($actorId,function(array $permissions)use($input,$actorId):array{
            $filters=['q'=>$this->text($input,'q',120),'cargo_id'=>null,'ativo'=>$this->text($input,'ativo',1)];
            if(!in_array($filters['ativo'],['','0','1'],true))throw new InvalidArgumentException('Filtro de situação inválido.');
            if(($input['cargo_id']??'')!=='')$filters['cargo_id']=$this->id($input['cargo_id']);
            $page=$input['pagina']??'1';
            if(!is_string($page) || !ctype_digit($page) || strlen($page)>7 || (int)$page<1 || (int)$page>1000000)throw new InvalidArgumentException('Página inválida.');
            $data=$this->users->page($filters,(int)$page);$allowed=[];$reset=[];
            $admins=$this->users->activeAdministratorCountForDisplay();
            foreach($data['items'] as $item){
                $reset[$item['id']]=(int)$item['id']!==$actorId&&$this->assignable($permissions,(int)$item['cargo_id']);
                $allowed[$item['id']]=$reset[$item['id']]&&!($item['ativo'] && $item['cargo_nome']==='Administrador' && $admins<=1);
            }
            return $data+['filters'=>$filters,'roles'=>$this->roles->all(),'canState'=>$allowed,'canReset'=>$reset];
        });
    }

    public function form(int $actorId): array
    {
        return $this->authorized($actorId,function(array $permissions):array{return ['roles'=>$this->options($permissions)];});
    }

    private function target(int $id, array $permissions): array
    {
        $target=$this->users->editable($id);
        if(!$target)throw new \OutOfBoundsException('Usuário não encontrado.');
        if(!$this->assignable($permissions,(int)$target['cargo_id']))throw new DomainException('Perfil do alvo excede seus privilégios.');
        return $target;
    }

    private function version(int $actorId, array $row, string $key): string
    {
        if($key==='')throw new \RuntimeException('Sessão de edição indisponível.');
        return hash_hmac('sha256',json_encode([$actorId,$row],JSON_THROW_ON_ERROR),$key);
    }

    public function editForm(int $actorId, int $id, string $key): array
    {
        return $this->authorized($actorId,function(array $permissions)use($actorId,$id,$key):array{
            $target=$this->target($id,$permissions);
            return ['values'=>$target,'roles'=>$this->options($permissions),'loginLocked'=>$this->users->linked($id),'version'=>$this->version($actorId,$target,$key)];
        },true);
    }

    public function update(int $actorId, int $id, array $input, string $key): array
    {
        try{return $this->authorized($actorId,function(array $permissions)use($actorId,$id,$input,$key):array{
            $old=$this->target($id,$permissions);
            if(!is_string($input['_versao']??null)||!hash_equals($this->version($actorId,$old,$key),$input['_versao']))throw new ConflitoEdicaoException('Os dados mudaram ou o formulário expirou. Reabra a edição antes de salvar.');
            if(array_diff(array_keys($input),['nome','login','email','matricula','cargo_id','_versao']))throw new InvalidArgumentException('O formulário contém campos não permitidos.');
            $data=['nome'=>$this->text($input,'nome',120,true),'login'=>$this->text($input,'login',60,true),'email'=>$this->text($input,'email',150),'matricula'=>$this->text($input,'matricula',30),'cargo_id'=>$this->id($input['cargo_id']??null)];
            if($data['email']!==''&&!filter_var($data['email'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Informe um e-mail válido ou deixe o campo vazio.');
            if($data['login']!==$old['login']){
                if($this->users->linked($id))throw new InvalidArgumentException('O login não pode mudar porque existem registros vinculados.');
                if($this->users->loginExists($data['login']))throw new InvalidArgumentException('Este identificador de login já está cadastrado.');
            }
            if(!$this->roles->active($data['cargo_id']))throw new InvalidArgumentException('Selecione um cargo ativo existente.');
            if(!$this->assignable($permissions,$data['cargo_id']))throw new DomainException('O cargo excede seus privilégios.');
            $admin=$this->roles->lockAdministrator();
            if((int)$old['ativo']===1&&(int)$old['cargo_id']===$admin&&$data['cargo_id']!==$admin&&$this->users->administratorCount($admin)<=1)throw new DomainException('Não é permitido remover o último Administrador ativo.');
            $before=[];$after=[];
            foreach($data as $field=>$value){
                $previous=$old[$field]??'';
                if((string)$previous!==(string)$value){
                    // Contatos são minimizados; a auditoria identifica a mudança sem copiá-los.
                    $before[$field]=in_array($field,['email','matricula'],true)?['preenchido'=>$previous!=='']:$previous;
                    $after[$field]=in_array($field,['email','matricula'],true)?['preenchido'=>$value!=='']:$value;
                }
            }
            if($after){$this->users->updateAdministrative($id,$data);$this->audit->userEdited($actorId,$id,$before,$after,gmdate('Y-m-d H:i:s'));}
            return ['id'=>$id,'changed'=>(bool)$after];
        },true);}catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062)throw new InvalidArgumentException('Este identificador de login já está cadastrado.');throw $e;}
    }

    private function stateTarget(int $id, array $permissions): array
    {
        $target=$this->users->stateDetails($id);
        if(!$target)throw new \OutOfBoundsException('Usuário não encontrado.');
        if(!$this->assignable($permissions,(int)$target['cargo_id']))throw new DomainException('Perfil do alvo excede seus privilégios.');
        return $target;
    }

    public function stateForm(int $actorId, int $id, string $key): array
    {
        return $this->authorized($actorId,function(array $permissions)use($actorId,$id,$key):array{
            $target=$this->stateTarget($id,$permissions);
            if($actorId===$id)throw new DomainException('Não é permitido alterar a situação da própria conta.');
            if((int)$target['ativo']===1 && (int)$target['cargo_id']===$this->roles->lockAdministrator()
                && $this->users->administratorCount((int)$target['cargo_id'])<=1)throw new DomainException('O último Administrador ativo deve ser preservado.');
            return ['target'=>$target,'version'=>$this->version($actorId,$target,$key),
                'pendingAdjustments'=>$this->users->pendingAdjustments($id)];
        },true);
    }

    public function changeState(int $actorId, int $id, array $input, string $key): array
    {
        return $this->authorized($actorId,function(array $permissions)use($actorId,$id,$input,$key):array{
            $old=$this->stateTarget($id,$permissions);
            if(!is_string($input['_versao']??null)||!hash_equals($this->version($actorId,$old,$key),$input['_versao']))
                throw new ConflitoEdicaoException('A situação ou os dados mudaram. Reabra a confirmação antes de continuar.');
            if(array_diff(array_keys($input),['_versao','acao','motivo','confirmar']))throw new InvalidArgumentException('O formulário contém campos não permitidos.');
            if(!in_array($input['acao']??null,['desativar','reativar'],true)||($input['confirmar']??null)!=='1')
                throw new InvalidArgumentException('Confirme a ação solicitada.');
            $active=$input['acao']==='reativar'?1:0;
            if((int)$old['ativo']===$active)throw new ConflitoEdicaoException('A conta já está nessa situação. Reabra a confirmação.');
            if($actorId===$id)throw new DomainException('Não é permitido alterar a situação da própria conta.');
            if($active&&!$this->roles->active((int)$old['cargo_id']))throw new DomainException('Reatribua um cargo ativo antes de reativar a conta.');
            if(!$active && (int)$old['cargo_id']===$this->roles->lockAdministrator()
                && $this->users->administratorCount((int)$old['cargo_id'])<=1)throw new DomainException('O último Administrador ativo deve ser preservado.');
            $reason=$active?$old['motivo_desativacao']:$this->text($input,'motivo',255,true);
            if($active && $this->text($input,'motivo',255)!=='')throw new InvalidArgumentException('A reativação não recebe um novo motivo de desativação.');
            $pending=$this->users->pendingAdjustments($id);
            $now=gmdate('Y-m-d H:i:s');
            $this->users->changeState($id,$active,$reason);
            if(!$active)(new SessaoRepository($this->pdo))->closeForDeactivation($id,$now);
            $this->audit->userStateChanged($actorId,$id,
                ['ativo'=>(int)$old['ativo'],'motivo_desativacao'=>$old['motivo_desativacao']],
                ['ativo'=>$active,'motivo_desativacao'=>$reason],$now);
            return ['id'=>$id,'ativo'=>$active,'pendingAdjustments'=>$pending];
        },true);
    }

    private function resetTarget(int $actorId,int $id,array $permissions): array
    {
        $row=$this->users->byId($id);
        if(!$row)throw new \OutOfBoundsException('Usuário não encontrado.');
        if($actorId===$id)throw new DomainException('Use a troca própria para alterar sua senha.');
        if(!$this->assignable($permissions,(int)$row['cargo_id']))throw new DomainException('O cargo do alvo excede seus privilégios.');
        return $row;
    }

    private function resetVersion(int $actorId,array $row,string $key): string
    {
        if($key==='')throw new \RuntimeException('Sessão indisponível.');
        $state=array_intersect_key($row,array_flip(['id','nome','login','cargo_id','cargo_ativo','ativo','troca_senha_obrigatoria','senha_hash']));
        return hash_hmac('sha256',json_encode(['RF007',$actorId,$state],JSON_THROW_ON_ERROR),$key);
    }

    public function resetForm(int $actorId,int $id,string $key): array
    {
        return $this->authorized($actorId,function(array $permissions)use($actorId,$id,$key):array{
            $row=$this->resetTarget($actorId,$id,$permissions);
            return ['target'=>array_intersect_key($row,array_flip(['id','nome','cargo_nome','ativo','cargo_ativo'])),
                'version'=>$this->resetVersion($actorId,$row,$key)];
        },true);
    }

    public function resetPassword(int $actorId,int $id,array $input,string $key): array
    {
        return $this->authorized($actorId,function(array $permissions)use($actorId,$id,$input,$key):array{
            $row=$this->resetTarget($actorId,$id,$permissions);
            if(!is_string($input['_versao']??null)||!hash_equals($this->resetVersion($actorId,$row,$key),$input['_versao']))
                throw new ConflitoEdicaoException('A credencial ou a conta mudou. Reabra a confirmação antes de continuar.');
            if(array_diff(array_keys($input),['_versao','confirmar'])||($input['confirmar']??null)!=='1')throw new InvalidArgumentException('Confirme a redefinição da senha.');
            $previous=$this->users->history($id,$this->policy['historico_senhas']+1);
            $protected=array_slice(array_values(array_unique(array_merge([$row['senha_hash']],$previous))),0,$this->policy['historico_senhas']);
            $password=PoliticaSenha::temporary($this->policy,$protected);
            $hash=password_hash($password,PASSWORD_DEFAULT);
            if(!is_string($hash))throw new \RuntimeException('Geração de credencial indisponível.');
            $now=gmdate('Y-m-d H:i:s');
            if(!in_array($row['senha_hash'],$previous,true))$this->users->rememberPassword($id,$row['senha_hash'],$now);
            $this->users->rememberPassword($id,$hash,$now);
            $this->users->resetPassword($id,$hash);
            $closed=(new SessaoRepository($this->pdo))->closeUser($id,$now);
            $this->audit->passwordReset($actorId,$id,$closed,$now);
            return ['id'=>$id,'provisoria'=>$password];
        },true);
    }

    public function create(int $actorId, array $input): array
    {
        try {
            return $this->authorized($actorId,function(array $permissions)use($actorId,$input):array{
                if(array_diff(array_keys($input),['nome','login','email','matricula','cargo_id']))throw new InvalidArgumentException('O formulário contém campos não permitidos.');
                $data=['nome'=>$this->text($input,'nome',120,true),'login'=>$this->text($input,'login',60,true),
                    'email'=>$this->text($input,'email',150),'matricula'=>$this->text($input,'matricula',30),'cargo_id'=>$this->id($input['cargo_id']??null)];
                if($data['email']!=='' && !filter_var($data['email'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Informe um e-mail válido ou deixe o campo vazio.');
                if(!$this->roles->active($data['cargo_id']))throw new InvalidArgumentException('Selecione um cargo ativo existente.');
                if(!$this->assignable($permissions,$data['cargo_id']))throw new DomainException('O cargo excede os privilégios que você pode atribuir.');
                if($this->users->loginExists($data['login']))throw new InvalidArgumentException('Este identificador de login já está cadastrado.');
                $password=PoliticaSenha::temporary($this->policy,[]);
                $hash=password_hash($password,PASSWORD_DEFAULT);$now=gmdate('Y-m-d H:i:s');
                $id=$this->users->create($data,$hash,$now);
                $this->users->rememberPassword($id,$hash,$now);
                $this->audit->userCreated($actorId,$id,$data['cargo_id'],$now);
                return ['id'=>$id,'login'=>$data['login'],'provisoria'=>$password];
            });
        } catch(PDOException $e) {
            // A restrição única continua a proteger duas requisições concorrentes.
            $driver=(int)($e->errorInfo[1]??0);
            if($driver===1062 || ($e->getCode()==='23000' && $driver===19))throw new InvalidArgumentException('O cadastro conflitou com um identificador já existente. Atualize a listagem.');
            throw $e;
        }
    }
}
