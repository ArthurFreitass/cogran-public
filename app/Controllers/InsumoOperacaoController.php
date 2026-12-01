<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Core\Response;
use Cogran\Middleware\CsrfMiddleware;
use Cogran\Services\{InsumoConsultaService,InsumoManutencaoService,ConflitoEdicaoException};

final class InsumoOperacaoController extends M2Controller
{
    public function handle(string $mode): void
    {
        $read=in_array($mode,['search','detail'],true);$permission=$read?'consultar_insumos':($mode==='params'?'configurar_reposicao':'gerenciar_insumos');
        if(!($context=$this->guard($permission)))return;
        $data=$context+['title'=>'Consulta de insumos','m2Section'=>'/insumos/consulta','mode'=>$mode];$actor=$context['user']->id;$id=null;$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$input=$_POST;unset($input['_csrf']);
        $reader=new InsumoConsultaService($this->connection(),$this->policy);$writer=new InsumoManutencaoService($this->connection(),$this->policy);
        try{
            if($mode==='search'){$this->render('m2/insumos-consulta',$data+$reader->search($actor,$_GET));return;}
            try{$id=$this->id();}catch(\InvalidArgumentException $e){Response::error('Identificador inválido.',400);return;}
            if($mode==='detail'){$this->render('m2/insumo-detalhe',$data+$reader->detail($actor,$id));return;}
            if($post){$out=$writer->save($actor,$id,$mode,$input,CsrfMiddleware::token());$_SESSION['m2_feedback']=$out['changed']?'Operação concluída. Versões novas respeitam a vigência informada.':'Nenhuma alteração foi necessária.';if($out['warning'])$_SESSION['m2_feedback'].=' '.$out['warning'];header('Location: '.$this->basePath.'/insumos/consulta',true,303);return;}
            $this->render($mode==='state'?'m2/insumo-situacao':'m2/insumo-manutencao',$data+$writer->form($actor,$id,$mode,CsrfMiddleware::token()));
        }catch(\DomainException $e){Response::error('Acesso negado para esta operação ou campo.',403);}
        catch(\OutOfBoundsException $e){Response::error('Insumo não encontrado.',404);}
        catch(ConflitoEdicaoException $e){http_response_code(409);$this->render('m2/conflito',$data+['error'=>$e->getMessage(),'returnPath'=>'/insumos/consulta']);}
        catch(\InvalidArgumentException $e){
            if($read||!$post||$id===null){Response::error($e->getMessage(),422);return;}
            $form=$writer->form($actor,$id,$mode,CsrfMiddleware::token());$fields=['codigo','nome','descricao','categoria_id','unidade_medida_id','estoque_minimo','dias_seguranca','prazo_reposicao_dias','janela_analise_dias','motivo','vigencia_custo','vigencia_parametros'];if($form['money'])$fields[]='custo_unitario';
            $form['values']=array_replace($form['values'],$this->values($input,array_values(array_intersect($fields,array_keys($input)))));$form['version']=is_string($input['_versao']??null)?$input['_versao']:'';
            http_response_code(422);$this->render($mode==='state'?'m2/insumo-situacao':'m2/insumo-manutencao',$data+['error'=>$e->getMessage()]+$form);
        }
    }
}
