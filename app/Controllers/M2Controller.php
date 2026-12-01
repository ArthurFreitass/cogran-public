<?php
declare(strict_types=1);
namespace Cogran\Controllers;

use Cogran\Core\{Database,Response,Session,View};
use Cogran\Middleware\{AutenticacaoMiddleware,CsrfMiddleware,PermissaoMiddleware};
use Cogran\Services\AutenticacaoService;
use PDO;

abstract class M2Controller
{
    public function __construct(protected string $basePath,protected array $policy,protected ?AutenticacaoService $authService=null,protected ?PDO $pdo=null) {}
    protected function connection(): PDO {if($this->pdo===null)$this->pdo=Database::connect();return $this->pdo;}
    protected function auth(): AutenticacaoService {if($this->authService===null)$this->authService=new AutenticacaoService($this->connection(),$this->policy);return $this->authService;}
    protected function guard(string $permission,?string $scope=null): ?array
    {
        $token=$_SESSION['auth_token']??null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');Response::error('Sua solicitação expirou. Atualize a página.',403);return null;
        }
        $user=is_string($token)?AutenticacaoMiddleware::user($this->auth()):null;
        if(!$user){$this->auth()->deniedRequest(is_string($token)?$token:null,'rota_privada');Session::destroy();header('Location: '.$this->basePath.'/login?aviso=sessao',true,303);return null;}
        if($user->trocaObrigatoria){header('Location: '.$this->basePath.'/alterar-senha',true,303);return null;}
        $permissions=$this->auth()->permissions($user->id);
        if(!PermissaoMiddleware::allows($permissions,$permission,$scope)){$this->auth()->denied($user->id,$permission);Response::error('Seu perfil não tem permissão para esta operação.',403);return null;}
        return compact('user','permissions');
    }
    protected function id(): int
    {
        return \Cogran\Services\DadosInsumo::integer($_GET['id']??null,1,4294967295);
    }
    protected function render(string $view,array $data): void
    {
        View::render($view,$data+['basePath'=>$this->basePath,'policy'=>$this->policy]);
    }
    protected function values(array $input,array $fields): array
    {
        $out=[];foreach($fields as $f)$out[$f]=is_string($input[$f]??null)?mb_substr($input[$f],0,500,'UTF-8'):'';return $out;
    }
}
