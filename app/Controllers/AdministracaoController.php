<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Services\{ParametroGlobalService,DadosInsumo};
use Cogran\Middleware\CsrfMiddleware;

final class AdministracaoController extends M4Controller
{
    public function handle(string $mode='index'): void
    {
        if(!($ctx=$this->context(['gerenciar_cargos_permissoes'])))return;
        $base=$ctx+['title'=>'Administração','m2Section'=>'/administracao','m9Page'=>true];
        try{
            $s=new ParametroGlobalService($this->connection(),$this->policy);$actor=$ctx['user']->id;
            if($mode==='index'){DadosInsumo::fields($_GET,[]);$this->render('administracao/index',$base+$s->listing($actor));return;}
            DadosInsumo::fields($_GET,['chave','pagina']);$name=DadosInsumo::text($_GET,'chave',60,true);
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){$in=$_POST;unset($in['_csrf']);$out=$s->save($actor,$name,$in,CsrfMiddleware::token());$_SESSION['m9_feedback']=$out['changed']?'Configuração atualizada. A versão anterior foi preservada.':'O valor já estava configurado. Nenhuma nova versão foi criada.';header('Location: '.$this->basePath.'/administracao/parametro?chave='.rawurlencode($name),true,303);return;}
            $data=$s->form($actor,$name,CsrfMiddleware::token(),DadosInsumo::integer($_GET['pagina']??'1',1,1000000));$data['feedback']=$_SESSION['m9_feedback']??null;unset($_SESSION['m9_feedback']);$this->render('administracao/parametro',$base+$data);
        }catch(\Throwable $e){$this->error($base,$e);}
    }
    private function error(array $ctx,\Throwable $e): void
    {
        $status=$e instanceof \Cogran\Services\ConflitoEdicaoException?409:($e instanceof \InvalidArgumentException?422:($e instanceof \DomainException?403:($e instanceof \RuntimeException&&$e->getCode()===503?503:500)));
        if($status===500)error_log('COGRAN M9: falha administrativa ('.get_class($e).').');http_response_code($status);$this->render('administracao/erro',$ctx+['message'=>$status===500?'Não foi possível concluir a operação. Consulte os dados atuais antes de tentar novamente.':$e->getMessage(),'back'=>'/administracao']);
    }
}
