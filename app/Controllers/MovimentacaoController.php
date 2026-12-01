<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Core\Response;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\{MovimentacaoService,DadosInsumo,ConflitoEdicaoException,PossivelDuplicidadeException};

final class MovimentacaoController extends M2Controller
{
    public function handle(string $mode='form'): void
    {
        $exit=in_array($mode,['exit','exit-detail'],true);$kind=$exit?'SAIDA':'ENTRADA';$view=$exit?'movimentacoes/saida':'movimentacoes/entrada';
        if(!($context=$this->guard($exit?'registrar_saidas':'registrar_entradas')))return;
        $data=$context+['title'=>$exit?'Registrar saída':'Registrar entrada','m2Section'=>$exit?'/movimentacoes/saida':'/movimentacoes','values'=>[]];
        $service=new MovimentacaoService($this->connection(),$this->policy);
        $actor=$context['user']->id;$key=CsrfMiddleware::token();
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$input=$_POST;unset($input['_csrf']);
        try{
            if(in_array($mode,['detail','exit-detail'],true)){
                try{$id=\Cogran\Services\DadosMovimentacao::id($_GET['id']??null);}catch(\InvalidArgumentException $e){Response::error('Identificador inválido.',400);return;}
                $this->render('movimentacoes/detalhe',$data+$service->detail($actor,$id,$kind));return;
            }
            if($post){
                $id=$exit?$service->exit($actor,$input,$key):$service->entry($actor,$input,$key);
                $_SESSION['entrada_feedback']=$exit?'Saída registrada com sucesso.':'Entrada registrada com sucesso.';
                header('Location: '.$this->basePath.($exit?'/movimentacoes/saida/detalhes?id=':'/movimentacoes/detalhes?id=').$id,true,303);return;
            }
            $id=null;
            if(isset($_GET['insumo_id'])&&$_GET['insumo_id']!==''){
                try{$id=DadosInsumo::integer($_GET['insumo_id'],1,4294967295);}catch(\InvalidArgumentException $e){Response::error('Insumo inválido.',400);return;}
            }
            $this->render($view,$data+$service->form($actor,$id,$key,$kind));
        }catch(PossivelDuplicidadeException $e){
            $id=DadosInsumo::integer($input['insumo_id']??null,1,4294967295);
            $form=$service->form($actor,$id,$key,'SAIDA');$form['version']=$input['_versao'];
            $data['values']=$this->values($input,['quantidade','ocorrencia','documento','motivo_movimentacao_id','justificativa_duplicidade']);
            http_response_code(422);$this->render($view,$data+['warning'=>$e->getMessage(),'duplicate'=>$e->confirmation]+$form);
        }catch(\DomainException $e){Response::error('Seu perfil não permite esta operação ou informação.',403);}
        catch(\OutOfBoundsException $e){Response::error($e->getMessage(),404);}
        catch(ConflitoEdicaoException $e){
            $form=$service->form($actor,null,$key,$kind);
            $data['values']=$this->values($input,['quantidade','ocorrencia','documento','fornecedor','motivo_movimentacao_id','justificativa_duplicidade']);
            if($form['money'])$data['values']+=$this->values($input,['custo_unitario']);
            http_response_code(409);$this->render($view,$data+['error'=>$e->getMessage()]+$form);
        }
        catch(\InvalidArgumentException $e){
            $id=null;try{$id=DadosInsumo::integer(($post?$input:$_GET)['insumo_id']??null,1,4294967295);}catch(\InvalidArgumentException $ignored){}
            try{$form=$service->form($actor,$id,$key,$kind);}catch(\InvalidArgumentException $ignored){$form=$service->form($actor,null,$key,$kind);}
            $values=$this->values($input,['quantidade','ocorrencia','documento','fornecedor','motivo_movimentacao_id','justificativa_duplicidade']);
            if($form['money'])$values+=$this->values($input,['custo_unitario']);
            if($post&&is_string($input['_versao']??null))$form['version']=$input['_versao'];
            http_response_code(422);$data['values']=$values;$this->render($view,$data+['error'=>$e->getMessage()]+$form);
        }
    }
}
