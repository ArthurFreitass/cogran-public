<?php
declare(strict_types=1);
namespace Cogran\Controllers;

use Cogran\Core\{Database,Session,Response,View};
use Cogran\Middleware\{AutenticacaoMiddleware,CsrfMiddleware,PermissaoMiddleware};
use Cogran\Services\{AutenticacaoService,CargoService,ConflitoEdicaoException};
use DomainException;
use InvalidArgumentException;

final class CargoPermissaoController
{
    public function __construct(private string $basePath,private array $policy,
        private ?AutenticacaoService $authService=null,private ?CargoService $cargoService=null) {}

    private function auth(): AutenticacaoService {return $this->authService??($this->authService=new AutenticacaoService(Database::connect(),$this->policy));}
    private function service(): CargoService {return $this->cargoService??($this->cargoService=new CargoService(Database::connect(),$this->policy));}
    private function guard(): ?array
    {
        $token=$_SESSION['auth_token']??null;$user=is_string($token)?AutenticacaoMiddleware::user($this->auth()):null;
        if(!$user){$this->auth()->deniedRequest(is_string($token)?$token:null,'rota_privada');Session::destroy();header('Location: '.$this->basePath.'/login?aviso=sessao',true,303);return null;}
        if($user->trocaObrigatoria){header('Location: '.$this->basePath.'/alterar-senha',true,303);return null;}
        $permissions=$this->auth()->permissions($user->id);
        if(!PermissaoMiddleware::allows($permissions,'gerenciar_cargos_permissoes')){
            $this->auth()->denied($user->id,'gerenciar_cargos_permissoes');Response::error('Seu perfil não permite gerenciar cargos.',403);return null;
        }
        return ['user'=>$user,'permissions'=>$permissions];
    }
    private function id(): int
    {
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        if($id===false||$id===null)throw new InvalidArgumentException('Identificador inválido.');return $id;
    }
    private function render(string $view,array $data): void {View::render($view,$data+['basePath'=>$this->basePath,'policy'=>$this->policy,'title'=>'Gestão de cargos']);}

    public function index(): void
    {
        if(!($context=$this->guard()))return;
        try{$data=$this->service()->listing($context['user']->id,$_GET);}
        catch(DomainException $e){Response::error('Acesso negado.',403);return;}
        catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);return;}
        $this->render('cargos/index',$context+$data);
    }
    public function newForm(): void {$this->form('novo');}
    public function editForm(): void {$this->form('editar');}
    public function cloneForm(): void {$this->form('clonar');}
    public function deactivateForm(): void {$this->form('inativar');}
    public function create(): void {$this->save('novo');}
    public function update(): void {$this->save('editar');}
    public function cloneRole(): void {$this->save('clonar');}
    public function deactivate(): void {$this->save('inativar');}

    private function form(string $mode): void
    {
        if(!($context=$this->guard()))return;
        try{$id=$mode==='novo'?null:$this->id();$data=$this->service()->form($context['user']->id,$id,$mode,CsrfMiddleware::token());}
        catch(\OutOfBoundsException $e){Response::error('Cargo não encontrado.',404);return;}
        catch(DomainException $e){Response::error($e->getMessage(),403);return;}
        catch(InvalidArgumentException $e){Response::error($e->getMessage(),400);return;}
        $this->render('cargos/form',$context+$data);
    }

    private function save(string $mode): void
    {
        if(!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $token=$_SESSION['auth_token']??null;$this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');
            Response::error('Sua solicitação expirou. Atualize a página.',403);return;
        }
        if(!($context=$this->guard()))return;
        try{
            $id=$mode==='novo'?null:$this->id();$input=$_POST;unset($input['_csrf']);
            $saved=$this->service()->save($context['user']->id,$id,$mode,$input,CsrfMiddleware::token());
        }catch(\OutOfBoundsException $e){Response::error('Cargo não encontrado.',404);return;}
        catch(DomainException $e){Response::error($e->getMessage(),403);return;}
        catch(ConflitoEdicaoException $e){
            http_response_code(409);$this->render('cargos/form',$context+['mode'=>$mode,'targetId'=>$id,'conflict'=>true,'error'=>$e->getMessage()]);return;
        }catch(InvalidArgumentException $e){
            if(!isset($input)){Response::error($e->getMessage(),400);return;}
            try{$data=$this->service()->form($context['user']->id,$id,$mode,CsrfMiddleware::token());}
            catch(DomainException $denied){Response::error('Acesso negado.',403);return;}
            catch(\OutOfBoundsException $missing){Response::error('Cargo não encontrado.',404);return;}
            foreach(['nome'=>60,'descricao'=>255] as $field=>$max)if(is_string($input[$field]??null)&&mb_check_encoding($input[$field],'UTF-8'))$data['values'][$field]=mb_substr($input[$field],0,$max,'UTF-8');
            if(in_array($input['ativo']??null,['0','1'],true))$data['values']['ativo']=(int)$input['ativo'];
            if($mode!=='inativar'){
                $data['values']['permissoes']=[];
                foreach($data['catalog'] as $p){$scope=is_array($input['permissoes']??null)?($input['permissoes'][$p['id']]??'NEGADA'):'NEGADA';
                    if(is_string($scope)&&in_array($scope,$p['escopos'],true))$data['values']['permissoes'][$p['codigo']]=$scope==='IRRESTRITO'?null:$scope;
                }
            }
            $data['warning']=CargoService::segregationWarning($data['values']['permissoes']);
            $data['version']=is_string($input['_versao']??null)&&preg_match('/\A[a-f0-9]{64}\z/',$input['_versao'])?$input['_versao']:'';
            http_response_code(422);$this->render('cargos/form',$context+$data+['error'=>$e->getMessage()]);return;
        }
        $_SESSION['cargo_notice']=$saved['changed']?'Configuração do cargo salva com sucesso.':'Nenhuma alteração foi necessária.';
        if($saved['warning'])$_SESSION['cargo_notice'].=' Atenção: solicitar e aprovar ajustes no mesmo cargo exige segregação por operação; autoaprovação não é permitida (RN025).';
        header('Location: '.$this->basePath.'/cargos',true,303);
    }
}
