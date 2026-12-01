<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Services\{ProducaoService,ParametroConsumoService,ConsumoService,DadosInsumo};
use Cogran\Middleware\CsrfMiddleware;

final class ConsumoController extends M4Controller
{
    protected function render(string $view,array $data): void
    {
        if($view==='inventarios/erro'){$view='consumo/erro';$data['title']='Produção e consumo';$data['m2Section']='/consumo';}
        parent::render($view,$data);
    }
    public function handle(string $mode='index'): void
    {
        $map=['novo'=>['registrar_producao'],'corrigir'=>['registrar_producao'],'confirmar'=>['confirmar_producao'],'reanalisar'=>['confirmar_producao'],'anular'=>['confirmar_producao'],'parametros'=>['configurar_parametros_consumo'],'historico'=>['consultar_consumo'],'efetivo'=>['configurar_parametros_consumo'],'comparar'=>['consultar_consumo'],'revisao'=>['configurar_parametros_consumo']];
        if(!($ctx=$this->context($map[$mode]??['consultar_consumo','registrar_producao','confirmar_producao'],'CONSUMO')))return;
        try{
            $s=new ProducaoService($this->connection(),$this->policy);$actor=$ctx['user']->id;$key=CsrfMiddleware::token();$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$input=$_POST;unset($input['_csrf']);$data=$ctx+['title'=>'Produção e consumo','m2Section'=>'/consumo','mode'=>$mode];
            if($mode==='novo'||$mode==='corrigir'){
                $previous=$mode==='corrigir'?$this->id():null;
                if($post){$id=$s->save($actor,$input,$key,$previous);$this->redirect('/consumo/producao?id='.$id,'Produção registrada sem baixa de estoque. Confirmação exige outro usuário autorizado.');return;}
                $form=$previous===null?$s->form($actor,$key):$s->detail($actor,$previous,$key);if($previous!==null)$form['version']=$form['correctionVersion'];$this->render('consumo/producao-form',$data+$form);return;
            }
            if($mode==='confirmar'||$mode==='reanalisar'||$mode==='anular'){
                $id=$this->id();if(!$post)throw new \InvalidArgumentException('Use o formulário da operação.');
                if($mode==='anular'){$s->annul($actor,$id,$input,$key);$message='Produção anulada. Compensações e histórico preservados.';}
                elseif($mode==='reanalisar'){$r=$s->reanalyze($actor,$id,$input,$key);$message=$r['pending']?'Consumo permanece pendente; confirmação original preservada, sem baixa parcial.':'Consumo reanalisado. Confirmação original preservada e consumos vinculados registrados.';}
                else{$r=$s->confirm($actor,$id,$input,$key);$message=$r['pending']?'Produção confirmada. Consumo pendente; nenhuma baixa parcial foi feita.':'Produção confirmada. Consumos vinculados registrados.';}
                $this->redirect('/consumo/producao?id='.$id,$message);return;
            }
            if($mode==='detalhe'){$this->render('consumo/producao-detalhe',$data+$s->detail($actor,$this->id(),$key));return;}
            if($mode==='parametros'||$mode==='historico'){
                $ps=new ParametroConsumoService($this->connection(),$this->policy);$id=$this->id();if($post){
                    try{$ps->save($actor,$id,$input,$key);}
                    catch(\InvalidArgumentException $e){
                        $form=$ps->form($actor,$id,$key);http_response_code(422);
                        $this->render('consumo/parametros-form',$data+$form+['submitted'=>$input,'formError'=>$e->getMessage()]);return;
                    }
                    $this->redirect('/consumo/parametros?id='.$id,'Nova versão do parâmetro registrada. Cálculos anteriores preservados.');return;
                }
                $form=$mode==='historico'?$ps->history($actor,$id):$ps->form($actor,$id,$key);$this->render($mode==='historico'?'consumo/parametros-historico':'consumo/parametros-form',$data+$form);return;
            }
            $cs=new ConsumoService($this->connection(),$this->policy);
            if($mode==='efetivo'){if($post){$cs->save($actor,$input,$key);$this->redirect('/consumo','Consumo efetivo registrado separadamente, sem alteração no estoque.');return;}$this->render('consumo/efetivo-form',$data+$cs->form($actor,$key));return;}
            if($mode==='comparar'||$mode==='revisao'){
                $filters=$_GET;unset($filters['id']);$result=isset($filters['insumo_id'])?($mode==='revisao'?$cs->review($actor,$filters):$cs->compare($actor,$filters)):[];
                $this->render('consumo/comparacao',$data+$result+['items'=>$s->index($actor)['items']]);return;
            }
            $this->render('consumo/index',$data+$s->index($actor));
        }catch(\Throwable $e){$this->failure($ctx,$e);}
    }
}
