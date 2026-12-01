<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\{AjusteService,DadosInsumo};

final class AjusteController extends M4Controller
{
    public function handle(string $mode='index'): void
    {
        $codes=$mode==='novo'?['solicitar_ajuste']:($mode==='decidir'?['aprovar_ajuste']:($mode==='complementar'?['registrar_producao']:['aprovar_ajuste','solicitar_ajuste','consultar_divergencias']));
        if(!($ctx=$this->context($codes,in_array($mode,['index','detalhe'],true)?'CONSUMO':null)))return;
        try{
            $s=new AjusteService($this->connection(),$this->policy);$actor=$ctx['user']->id;$key=CsrfMiddleware::token();$input=$_POST;unset($input['_csrf']);$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
            $data=$ctx+['title'=>'Solicitações de ajuste','m2Section'=>'/ajustes'];
            if($mode==='novo'){
                if($post){$id=$s->request($actor,$input,$key);$this->redirect('/ajustes/detalhes?id='.$id,'Solicitação criada. O saldo será alterado somente após aprovação válida.');return;}
                $divergence=($_GET['divergencia_id']??'')===''?null:DadosInsumo::integer($_GET['divergencia_id'],1,4294967295);$item=($_GET['insumo_id']??'')===''?null:DadosInsumo::integer($_GET['insumo_id'],1,4294967295);
                $this->render('inventarios/ajuste-novo',$data+$s->newForm($actor,$divergence,$item,$key));return;
            }
            if($mode==='index'){$this->render('inventarios/ajustes',$data+$s->search($actor,$_GET));return;}
            $id=$this->id();
            if($post){if($mode==='complementar')$s->complement($actor,$id,$input,$key);else $s->decide($actor,$id,$input,$key);$this->redirect('/ajustes/detalhes?id='.$id,'Registro concluído. Consulte a situação e a trilha abaixo.');return;}
            $this->render('inventarios/ajuste-detalhe',$data+$s->detail($actor,$id,$key));
        }catch(\Throwable $e){$this->failure($ctx,$e);}
    }
}
