<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Core\{Response,Session};
use Cogran\Middleware\{AutenticacaoMiddleware,CsrfMiddleware};
use Cogran\Services\AutorizacaoService;

abstract class M4Controller extends M2Controller
{
    protected function render(string $view,array $data): void
    {
        if(isset($data['events']))$data['treatmentEvents']=(new \Cogran\Services\TrilhaTratamentoService($this->connection()))->present($data['events'],$data);
        parent::render($view,$data);
    }
    protected function context(array $codes,?string $scope=null): ?array
    {
        $token=$_SESSION['auth_token']??null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!CsrfMiddleware::valid($_POST['_csrf']??null)){
            $this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');Response::error('Sua solicitação expirou. Atualize a página.',403);return null;
        }
        $user=is_string($token)?AutenticacaoMiddleware::user($this->auth()):null;
        if(!$user){$this->auth()->deniedRequest(is_string($token)?$token:null,'rota_privada');Session::destroy();header('Location: '.$this->basePath.'/login?aviso=sessao',true,303);return null;}
        if($user->trocaObrigatoria){header('Location: '.$this->basePath.'/alterar-senha',true,303);return null;}
        $permissions=$this->auth()->permissions($user->id);
        foreach($codes as $code)if(AutorizacaoService::allows($permissions,$code,$scope))return compact('user','permissions');
        $this->auth()->denied($user->id,$codes[0]);Response::error('Seu perfil não tem permissão para esta operação.',403);return null;
    }
    protected function failure(array $context,\Throwable $e): void
    {
        $status=500;$message='Não foi possível concluir a operação. Consulte novamente antes de reenviar.';
        if($e instanceof \Cogran\Services\EstruturaInventarioPendenteException||$e instanceof \Cogran\Services\EstruturaConsumoPendenteException){$status=503;$message=$e->getMessage();}
        elseif($e instanceof \Cogran\Services\ConflitoEdicaoException){$status=409;$message=$e->getMessage();}
        elseif($e instanceof \DomainException){$status=403;$message=$e->getMessage();}
        elseif($e instanceof \OutOfBoundsException){$status=404;$message=$e->getMessage();}
        elseif($e instanceof \InvalidArgumentException){$status=422;$message=$e->getMessage();}
        if($status===500)error_log('COGRAN M4: falha interna ('.get_class($e).'; '.basename($e->getFile()).':'.$e->getLine().').');
        // Erros técnicos não exibem SQL, parâmetros ou dados de configuração.
        http_response_code($status);$this->render('inventarios/erro',$context+['title'=>'Controle de inventário','m2Section'=>'/inventarios','message'=>$message,'status'=>$status]);
    }
    protected function redirect(string $path,string $message): void {$_SESSION['m4_feedback']=$message;header('Location: '.$this->basePath.$path,true,303);}
}
