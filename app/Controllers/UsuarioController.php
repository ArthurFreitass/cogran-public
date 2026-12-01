<?php
declare(strict_types=1);
namespace Cogran\Controllers;

use Cogran\Core\{Database,Response,Session,View};
use Cogran\Middleware\{AutenticacaoMiddleware,CsrfMiddleware,PermissaoMiddleware};
use Cogran\Services\{AutenticacaoService,UsuarioService,ConflitoEdicaoException};
use DomainException;
use InvalidArgumentException;

final class UsuarioController
{
    public function __construct(private string $basePath, private array $policy,
        private ?AutenticacaoService $authService=null, private ?UsuarioService $userService=null) {}

    private function auth(): AutenticacaoService
    {
        if($this->authService===null)$this->authService=new AutenticacaoService(Database::connect(),$this->policy);
        return $this->authService;
    }

    private function service(): UsuarioService
    {
        if($this->userService===null)$this->userService=new UsuarioService(Database::connect(),$this->policy);
        return $this->userService;
    }

    private function guard(): ?array
    {
        $user=isset($_SESSION['auth_token'])?AutenticacaoMiddleware::user($this->auth()):null;
        if(!$user){
            $token=$_SESSION['auth_token']??null;
            $this->auth()->deniedRequest(is_string($token)?$token:null,'rota_privada');
            Session::destroy();header('Location: '.$this->basePath.'/login?aviso=sessao',true,303);return null;
        }
        if($user->trocaObrigatoria){header('Location: '.$this->basePath.'/alterar-senha',true,303);return null;}
        $permissions=$this->auth()->permissions($user->id);
        if(!PermissaoMiddleware::allows($permissions,'gerenciar_usuarios')){
            $this->auth()->denied($user->id,'gerenciar_usuarios');
            Response::error('Seu perfil não tem permissão para gerenciar usuários.',403);return null;
        }
        return ['user'=>$user,'permissions'=>$permissions];
    }

    private function render(string $template, array $data): void
    {
        View::render($template,$data+['basePath'=>$this->basePath,'policy'=>$this->policy]);
    }

    public function index(): void
    {
        if(!($context=$this->guard()))return;
        try{$data=$this->service()->listing($context['user']->id,$_GET);}
        catch(DomainException $e){Response::error('Acesso negado.',403);return;}
        catch(InvalidArgumentException $e){Response::error($e->getMessage(),422);return;}
        $this->render('usuarios/index',$context+$data+['title'=>'Usuários']);
    }

    public function newForm(): void
    {
        if(!($context=$this->guard()))return;
        try{$data=$this->service()->form($context['user']->id);}
        catch(DomainException $e){Response::error('Acesso negado.',403);return;}
        $this->render('usuarios/cadastro',$context+$data+['title'=>'Cadastrar usuário','values'=>[]]);
    }

    public function create(): void
    {
        if(!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $token=$_SESSION['auth_token']??null;
            $this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');
            Response::error('Sua solicitação expirou. Atualize a página e tente novamente.',403);return;
        }
        if(!($context=$this->guard()))return;
        $input=$_POST;unset($input['_csrf']);
        try{$created=$this->service()->create($context['user']->id,$input);}
        catch(DomainException $e){Response::error('O cadastro não é permitido para seu perfil e cargo selecionado.',403);return;}
        catch(InvalidArgumentException $e){
            try{$data=$this->service()->form($context['user']->id);}
            catch(DomainException $denied){Response::error('Acesso negado.',403);return;}
            $values=[];
            foreach(['nome'=>120,'login'=>60,'email'=>150,'matricula'=>30,'cargo_id'=>10] as $key=>$limit){
                $values[$key]=is_string($input[$key]??null)?mb_substr($input[$key],0,$limit,'UTF-8'):'';
            }
            http_response_code(422);
            $this->render('usuarios/cadastro',$context+$data+['title'=>'Cadastrar usuário','values'=>$values,'error'=>$e->getMessage()]);return;
        }
        // Exibição única na resposta: nunca guardar a provisória em sessão/URL/log.
        header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');http_response_code(201);
        $this->render('usuarios/criado',$context+['title'=>'Cadastrar usuário','created'=>$created]);
        unset($created);
    }

    private function editId(): int
    {
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        if($id===false||$id===null)throw new InvalidArgumentException('Identificador inválido.');
        return $id;
    }

    public function editForm(): void
    {
        if(!($context=$this->guard()))return;
        try{$id=$this->editId();$data=$this->service()->editForm($context['user']->id,$id,CsrfMiddleware::token());}
        catch(\OutOfBoundsException $e){Response::error('Usuário não encontrado.',404);return;}
        catch(DomainException $e){Response::error('Acesso negado para editar esta conta.',403);return;}
        catch(InvalidArgumentException $e){Response::error($e->getMessage(),400);return;}
        $this->render('usuarios/edicao',$context+$data+['title'=>'Editar usuário']);
    }

    private function protectResetResponse(): void
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');header('Expires: 0');header('Referrer-Policy: no-referrer');
    }

    public function resetForm(): void
    {
        $this->protectResetResponse();
        if(!($context=$this->guard()))return;
        try{$id=$this->editId();$data=$this->service()->resetForm($context['user']->id,$id,CsrfMiddleware::token());}
        catch(\OutOfBoundsException $e){Response::error('Usuário não encontrado.',404);return;}
        catch(DomainException $e){Response::error($e->getMessage(),403);return;}
        catch(InvalidArgumentException $e){Response::error('Identificador inválido.',400);return;}
        $this->render('usuarios/redefinir-senha',$context+$data+['title'=>'Redefinir senha']);
    }

    public function resetPassword(): void
    {
        $this->protectResetResponse();
        if(!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $token=$_SESSION['auth_token']??null;$this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');
            Response::error('Sua solicitação expirou. Atualize a página.',403);return;
        }
        if(!($context=$this->guard()))return;
        try{
            $id=$this->editId();$input=$_POST;unset($input['_csrf']);
            $reset=$this->service()->resetPassword($context['user']->id,$id,$input,CsrfMiddleware::token());
        }catch(\OutOfBoundsException $e){Response::error('Usuário não encontrado.',404);return;}
        catch(DomainException $e){Response::error($e->getMessage(),403);return;}
        catch(ConflitoEdicaoException $e){
            http_response_code(409);$this->render('usuarios/redefinir-senha',$context+['title'=>'Redefinir senha','conflict'=>true,'targetId'=>$id,'error'=>$e->getMessage()]);return;
        }catch(InvalidArgumentException $e){
            if(!isset($id)){Response::error('Identificador inválido.',400);return;}
            try{$data=$this->service()->resetForm($context['user']->id,$id,CsrfMiddleware::token());}
            catch(DomainException $denied){Response::error('Acesso negado.',403);return;}
            catch(\OutOfBoundsException $missing){Response::error('Usuário não encontrado.',404);return;}
            $data['version']=is_string($input['_versao']??null)&&preg_match('/\A[a-f0-9]{64}\z/',$input['_versao'])?$input['_versao']:'';
            http_response_code(422);$this->render('usuarios/redefinir-senha',$context+$data+['title'=>'Redefinir senha','error'=>$e->getMessage()]);return;
        }
        // Resposta única após commit. Nenhuma senha/handle é guardado em sessão ou URL.
        http_response_code(200);
        try{$this->render('usuarios/senha-redefinida',$context+['title'=>'Redefinir senha','reset'=>$reset]);}
        finally{unset($reset);}
    }

    public function stateForm(): void
    {
        if(!($context=$this->guard()))return;
        try{$id=$this->editId();$data=$this->service()->stateForm($context['user']->id,$id,CsrfMiddleware::token());}
        catch(\OutOfBoundsException $e){Response::error('Usuário não encontrado.',404);return;}
        catch(DomainException $e){Response::error('Ação não permitida para esta conta ou perfil.',403);return;}
        catch(InvalidArgumentException $e){Response::error('Identificador inválido.',400);return;}
        $this->render('usuarios/situacao',$context+$data+['title'=>'Situação do usuário']);
    }

    public function changeState(): void
    {
        if(!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $token=$_SESSION['auth_token']??null;$this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');
            Response::error('Sua solicitação expirou. Atualize a página e tente novamente.',403);return;
        }
        if(!($context=$this->guard()))return;
        try{
            $id=$this->editId();$input=$_POST;unset($input['_csrf']);
            $saved=$this->service()->changeState($context['user']->id,$id,$input,CsrfMiddleware::token());
        }catch(\OutOfBoundsException $e){Response::error('Usuário não encontrado.',404);return;}
        catch(DomainException $e){Response::error('Ação não permitida: confira seu perfil, a própria conta e o último Administrador.',403);return;}
        catch(ConflitoEdicaoException $e){
            http_response_code(409);$this->render('usuarios/situacao',$context+['title'=>'Situação do usuário','conflict'=>true,'targetId'=>$id,'error'=>$e->getMessage()]);return;
        }catch(InvalidArgumentException $e){
            if(!isset($id)){Response::error('Identificador inválido.',400);return;}
            try{$data=$this->service()->stateForm($context['user']->id,$id,CsrfMiddleware::token());}
            catch(DomainException $denied){Response::error('Ação não permitida.',403);return;}
            catch(\OutOfBoundsException $missing){Response::error('Usuário não encontrado.',404);return;}
            $data['reason']=is_string($input['motivo']??null)?mb_substr($input['motivo'],0,255,'UTF-8'):'';
            // Não converter um formulário antigo em versão nova após erro de validação.
            $data['version']=is_string($input['_versao']??null)?$input['_versao']:'';
            http_response_code(422);$this->render('usuarios/situacao',$context+$data+['title'=>'Situação do usuário','error'=>$e->getMessage()]);return;
        }
        $_SESSION['usuario_editado']=$saved['ativo']?'Usuário reativado com sucesso.':'Usuário desativado com sucesso.';
        if($saved['pendingAdjustments']>0)$_SESSION['usuario_editado'].=' Há solicitações de ajuste pendentes; elas foram preservadas.';
        header('Location: '.$this->basePath.'/usuarios',true,303);
    }

    public function update(): void
    {
        if(!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $token=$_SESSION['auth_token']??null;$this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');
            Response::error('Sua solicitação expirou. Atualize a página e tente novamente.',403);return;
        }
        if(!($context=$this->guard()))return;
        try{
            $id=$this->editId();$input=$_POST;unset($input['_csrf']);
            $saved=$this->service()->update($context['user']->id,$id,$input,CsrfMiddleware::token());
        }catch(\OutOfBoundsException $e){Response::error('Usuário não encontrado.',404);return;}
        catch(DomainException $e){Response::error('A edição não é permitida para seu perfil ou deixaria o sistema sem Administrador ativo.',403);return;}
        catch(ConflitoEdicaoException $e){
            http_response_code(409);
            $this->render('usuarios/edicao',$context+['title'=>'Editar usuário','conflict'=>true,'targetId'=>$id,'error'=>$e->getMessage()]);return;
        }catch(InvalidArgumentException $e){
            if(!isset($id)){Response::error('Identificador inválido.',400);return;}
            try{$data=$this->service()->editForm($context['user']->id,$id,CsrfMiddleware::token());}
            catch(DomainException $denied){Response::error('Acesso negado.',403);return;}
            catch(\OutOfBoundsException $missing){Response::error('Usuário não encontrado.',404);return;}
            foreach(['nome'=>120,'login'=>60,'email'=>150,'matricula'=>30,'cargo_id'=>10] as $k=>$limit)if(is_string($input[$k]??null))$data['values'][$k]=mb_substr($input[$k],0,$limit,'UTF-8');
            $data['version']=is_string($input['_versao']??null)?$input['_versao']:'';
            http_response_code(422);$this->render('usuarios/edicao',$context+$data+['title'=>'Editar usuário','error'=>$e->getMessage()]);return;
        }
        $_SESSION['usuario_editado']=$saved['changed']?'Usuário atualizado com sucesso.':'Nenhuma alteração foi necessária.';
        header('Location: '.$this->basePath.'/usuarios',true,303);
    }
}
