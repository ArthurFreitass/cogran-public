<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\InventarioService;

final class InventarioController extends M4Controller
{
    public function handle(string $mode='index'): void
    {
        $permissions=['novo'=>['realizar_inventario'],'contagem'=>['realizar_inventario'],'iniciar'=>['realizar_inventario'],'encerrar'=>['encerrar_inventario'],'cancelar'=>['encerrar_inventario'],'divergencias'=>['consultar_divergencias'],'analise'=>['consultar_divergencias'],'classificar'=>['consultar_divergencias']];
        $scope=in_array($mode,['index','historico','detalhe'],true)?'CONSUMO':null;
        if(!($ctx=$this->context($permissions[$mode]??['realizar_inventario','encerrar_inventario','consultar_divergencias'],$scope)))return;
        try{
            $s=new InventarioService($this->connection(),$this->policy);$actor=$ctx['user']->id;$key=CsrfMiddleware::token();$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$input=$_POST;unset($input['_csrf']);
            $data=$ctx+['title'=>'Inventários','m2Section'=>'/inventarios','mode'=>$mode];
            if($mode==='novo'){
                if($post){$id=$s->open($actor,$input,$key);$this->redirect('/inventarios/detalhes?id='.$id,'Inventário aberto. Fotografia do corte preservada.');return;}
                $this->render('inventarios/novo',$data+$s->newForm($actor,$key));return;
            }
            if(in_array($mode,['index','historico'],true)){$this->render('inventarios/index',$data+$s->search($actor,$_GET));return;}
            if($mode==='divergencias'){$this->render('inventarios/divergencias',$data+$s->divergences($actor,$_GET));return;}
            $id=$this->id();
            if($post){
                if($mode==='contagem')$s->count($actor,$id,$input,$key);
                elseif($mode==='iniciar')$s->start($actor,$id,$input,$key);
                elseif($mode==='encerrar')$s->close($actor,$id,$input,$key);
                elseif($mode==='cancelar')$s->cancel($actor,$id,$input,$key);
                elseif($mode==='classificar')$s->classify($actor,$id,$input,$key);
                else throw new \InvalidArgumentException('Operação inválida.');
                $path=$mode==='classificar'?'/inventarios/divergencias/detalhes':(in_array($mode,['contagem','iniciar'],true)?'/inventarios/contagem':'/inventarios/detalhes');$this->redirect($path.'?id='.$id,'Operação registrada com sucesso.');return;
            }
            if($mode==='contagem')$this->render('inventarios/contagem',$data+$s->countForm($actor,$id,$key,($_GET['pagina']??'')===''?1:\Cogran\Services\DadosInsumo::integer($_GET['pagina'],1,1000000)));
            elseif($mode==='encerrar')$this->render('inventarios/encerrar',$data+$s->closeForm($actor,$id,$key));
            elseif($mode==='analise')$this->render('inventarios/analise',$data+$s->analysis($actor,$id,$key));
            else $this->render('inventarios/detalhe',$data+$s->detail($actor,$id,$key));
        }catch(\Throwable $e){$this->failure($ctx,$e);}
    }
}
