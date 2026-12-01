<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Core\Response;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\{MovimentacaoComplementarService,DadosMovimentacao,DadosInsumo,PossivelDuplicidadeException,ConflitoEdicaoException};

final class MovimentacaoComplementarController extends M2Controller
{
    public function handle(string $kind): void
    {
        if(!($context=$this->guard(MovimentacaoComplementarService::permission($kind))))return;
        $s=new MovimentacaoComplementarService($this->connection(),$this->policy);$actor=$context['user']->id;$key=CsrfMiddleware::token();
        $paths=['PERDA'=>'perda','DEVOLUCAO'=>'devolucao','CONSUMO'=>'consumo','ESTORNO'=>'estorno'];
        $labels=['PERDA'=>'Registrar perda','DEVOLUCAO'=>'Registrar devolução','CONSUMO'=>'Registrar consumo manual','ESTORNO'=>'Estornar movimentação'];
        $path='/movimentacoes/'.$paths[$kind];$data=$context+['title'=>$labels[$kind],'m2Section'=>$path,'path'=>$path,'values'=>[]];$input=$_POST;unset($input['_csrf']);
        $render=function(?int $item,?int $origin,array $extra=[],int $status=200)use($s,$actor,$kind,$key,$data,$input):void{
            $form=$s->form($actor,$kind,$item,$origin,$key);
            $data['values']=$input?$this->values($input,['quantidade','ocorrencia','documento','justificativa','motivo_movimentacao_id','justificativa_duplicidade']):[];
            if(isset($input['_versao'])&&is_string($input['_versao']))$form['version']=$input['_versao'];
            http_response_code($status);$this->render('movimentacoes/complementar',$data+$extra+$form);
        };
        try{
            $origin=null;$item=null;
            $query=($_SERVER['REQUEST_METHOD']??'GET')==='POST'?$input:$_GET;
            if(($query['origem_id']??'')!=='')$origin=DadosMovimentacao::id($query['origem_id']);
            if(($query['insumo_id']??'')!=='')$item=DadosInsumo::integer($query['insumo_id'],1,4294967295);
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                $id=$s->register($actor,$kind,$input,$key);$_SESSION['entrada_feedback']='Movimentação registrada com sucesso.';
                header('Location: '.$this->basePath.'/movimentacoes/historico/detalhes?id='.$id,true,303);return;
            }
            $render($item,$origin);
        }catch(PossivelDuplicidadeException $e){$render($item,$origin,['warning'=>$e->getMessage(),'duplicate'=>$e->confirmation],422);}
        catch(\DomainException $e){Response::error('Seu perfil não permite esta operação.',403);}
        catch(\OutOfBoundsException $e){
            http_response_code(404);header('Cache-Control: no-store');
            $this->render('movimentacoes/nao-encontrada',$data);
        }
        catch(ConflitoEdicaoException $e){$render(null,null,['error'=>$e->getMessage()],409);}
        catch(\InvalidArgumentException $e){
            try{$render($item,$origin,['error'=>$e->getMessage()],422);}
            catch(\InvalidArgumentException $ignored){$render(null,null,['error'=>$e->getMessage()],422);}
        }
    }
}
