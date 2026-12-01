<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Services\{IndicadorService,AlertaService,DadosInsumo};
use Cogran\Middleware\{AutenticacaoMiddleware,CsrfMiddleware};
use Cogran\Core\{Response,Session};
final class DashboardController extends M4Controller
{
    private function access(): ?array
    {
        $token=$_SESSION['auth_token']??null;
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&!CsrfMiddleware::valid($_POST['_csrf']??null)){$this->auth()->deniedRequest(is_string($token)?$token:null,'csrf');Response::error('Sua solicitação expirou. Atualize a página.',403);return null;}
        $user=is_string($token)?AutenticacaoMiddleware::user($this->auth()):null;
        if(!$user){$this->auth()->deniedRequest(is_string($token)?$token:null,'rota_privada');Session::destroy();header('Location: '.$this->basePath.'/login?aviso=sessao',true,303);return null;}
        if($user->trocaObrigatoria){header('Location: '.$this->basePath.'/alterar-senha',true,303);return null;}
        try{$permissions=(new IndicadorService($this->connection(),$this->policy))->permissions($user->id);}catch(\DomainException $e){$this->auth()->denied($user->id,'visualizar_dashboard');Response::error('Seu perfil não tem permissão para este painel.',403);return null;}
        return compact('user','permissions');
    }
    public function handle(string $mode='dashboard'): void
    {
        if(!($ctx=$this->access()))return;$actor=$ctx['user']->id;$alerts=new AlertaService($this->connection(),$this->policy);
        $base=$ctx+['title'=>$mode==='dashboard'?'Visão geral do PCP':($mode==='cronograma'?'Planejamento de estoque':'Central de alertas'),'mode'=>$mode,'m2Section'=>'/'.$mode,'m7Page'=>true];
        try{
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                $in=$_POST;unset($in['_csrf']);
                if($mode==='reconhecer'){DadosInsumo::fields($in,['id']);$alerts->recognize($actor,DadosInsumo::integer($in['id']??null,1,4294967295));$message='Reconhecimento concluído. O histórico foi preservado.';}
                elseif($mode==='configurar'){$alerts->configure($actor,$in,CsrfMiddleware::token());$message='Prazos atualizados com rastreabilidade.';}
                elseif($mode==='avaliar'){DadosInsumo::fields($in,[]);$r=$alerts->evaluate($actor);$message='Condições atualizadas: '.$r['novos'].' novos alertas e '.$r['encerrados'].' encerrados.';}
                else throw new \InvalidArgumentException('Ação inválida.');
                $this->redirect('/alertas',$message);return;
            }
            if($mode==='alertas'){$data=$alerts->listing($actor,$_GET);$data['version']=$data['canManage']?$alerts->formVersion($actor,CsrfMiddleware::token()):'';$this->render('dashboard/alertas',$base+$data);return;}
            if($mode==='cronograma'&&($ctx['permissions']['visualizar_dashboard']!==null||!\Cogran\Services\AutorizacaoService::allows($ctx['permissions'],'consultar_insumos')))throw new \DomainException('O cronograma requer acesso completo às consultas de estoque.');
            $data=(new IndicadorService($this->connection(),$this->policy))->dashboard($actor,$_GET);
            $data['alerts']=$alerts->listing($actor,[])['rows'];$this->render($mode==='cronograma'?'dashboard/cronograma':'dashboard/painel',$base+$data);
        }catch(\Throwable $e){$status=$e instanceof \DomainException?403:($e instanceof \InvalidArgumentException?422:($e instanceof \Cogran\Services\ConflitoEdicaoException?409:($e instanceof \RuntimeException&&$e->getCode()===503?503:500)));
            $message=$status===500?'Não foi possível atualizar o painel. Tente novamente ou informe o responsável.':$e->getMessage();
            if($status===500)error_log('COGRAN M7: falha interna ('.get_class($e).').');http_response_code($status);$this->render('dashboard/erro',$base+['message'=>$message]);}
    }
}
