<?php
declare(strict_types=1);
namespace Cogran\Controllers;

use Cogran\Core\Response;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\{CatalogoInsumoService,ConflitoEdicaoException};

final class CatalogoInsumoController extends M2Controller
{
    public function handle(string $type,string $mode): void
    {
        if(!($context=$this->guard('gerenciar_categorias_unidades')))return;
        $service=new CatalogoInsumoService($this->connection(),$this->policy);
        $category=$type==='categoria';$path=$category?'/categorias':'/unidades-medida';
        $data=$context+['title'=>$category?'Categorias':'Unidades de medida','m2Section'=>$path,'type'=>$type,'mode'=>$mode,'path'=>$path];
        $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$id=null;$input=$_POST;unset($input['_csrf']);
        try{
            if($mode==='list'){$this->render('m2/catalogo-lista',$data+$service->listing($context['user']->id,$type,$_GET));return;}
            if(in_array($mode,['edit','deactivate'],true)){
                try{$id=$this->id();}catch(\InvalidArgumentException $e){Response::error('Identificador inválido.',400);return;}
            }
            if($post){$service->save($context['user']->id,$type,$id,$input,CsrfMiddleware::token(),$mode==='deactivate');$_SESSION['m2_feedback']='Operação concluída com sucesso.';header('Location: '.$this->basePath.$path,true,303);return;}
            $this->render('m2/catalogo-form',$data+['targetId'=>$id]+$service->form($context['user']->id,$type,$id,CsrfMiddleware::token()));
        }catch(\DomainException $e){Response::error('Acesso negado.',403);}
        catch(\OutOfBoundsException $e){Response::error('Registro não encontrado.',404);}
        catch(ConflitoEdicaoException $e){http_response_code(409);$this->render('m2/conflito',$data+['error'=>$e->getMessage(),'returnPath'=>$path]);}
        catch(\InvalidArgumentException $e){
            if(!$post){Response::error($e->getMessage(),422);return;}
            $form=$service->form($context['user']->id,$type,$id,CsrfMiddleware::token());
            $form['values']=array_replace($form['values'],$this->values($input,$category?['nome','descricao']:['sigla','nome','casas_decimais']));
            $form['version']=is_string($input['_versao']??null)?$input['_versao']:'';
            http_response_code(422);$this->render('m2/catalogo-form',$data+['targetId'=>$id,'error'=>$e->getMessage()]+$form);
        }
    }
}
