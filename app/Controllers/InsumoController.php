<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Core\Response;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\{InsumoService,ConflitoEdicaoException};

final class InsumoController extends M2Controller
{
    public function handle(string $mode): void
    {
        if(!($context=$this->guard('gerenciar_insumos')))return;
        $service=new InsumoService($this->connection(),$this->policy);$data=$context+['title'=>'Cadastro de insumos','m2Section'=>'/insumos'];
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$input=$_POST;unset($input['_csrf']);
        try{
            if($mode==='list'){$this->render('m2/insumos-lista',$data+$service->listing($context['user']->id,$_GET));return;}
            if($post){$result=$service->create($context['user']->id,$input,CsrfMiddleware::token());$_SESSION['m2_feedback']='Insumo cadastrado com sucesso. '.($result['movement']===null?'Saldo inicial zero, sem movimentação.':'Entrada inicial registrada na mesma operação.');header('Location: '.$this->basePath.'/insumos',true,303);return;}
            $this->render('m2/insumo-form',$data+['values'=>[]]+$service->form($context['user']->id,CsrfMiddleware::token()));
        }catch(\DomainException $e){Response::error('Acesso negado. Saldo inicial positivo exige também permissão para entradas.',403);}
        catch(ConflitoEdicaoException $e){http_response_code(409);$this->render('m2/conflito',$data+['error'=>$e->getMessage(),'returnPath'=>'/insumos/novo']);}
        catch(\InvalidArgumentException $e){
            if(!$post){Response::error($e->getMessage(),422);return;}
            $form=$service->form($context['user']->id,CsrfMiddleware::token());$form['version']=is_string($input['_versao']??null)?$input['_versao']:'';
            $values=$this->values($input,['codigo','nome','descricao','categoria_id','unidade_medida_id','custo_unitario','estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias','saldo_inicial']);
            http_response_code(422);$this->render('m2/insumo-form',$data+['values'=>$values,'error'=>$e->getMessage(),'similarWarning'=>str_contains($e->getMessage(),'nome semelhante')]+$form);
        }
    }
}
