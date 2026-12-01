<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Services\{RelatorioService,RelatorioCatalogo,DadosInsumo};
use Cogran\Middleware\CsrfMiddleware;

final class RelatorioController extends M4Controller
{
    public function handle(string $mode='index'): void
    {
        if(!($ctx=$this->context(['visualizar_relatorios'],'CONSUMO')))return;
        $data=$ctx+['title'=>'Relatórios','m2Section'=>'/relatorios','m7Page'=>true,'m8Page'=>true];
        try{
            $s=new RelatorioService($this->connection(),$this->policy);$form=$s->form($ctx['user']->id);
            if($mode==='imprimir'){
                DadosInsumo::fields($_POST,['_csrf']);$snapshot=$_SESSION['m8_report']??[];
                $result=$s->printSnapshot($ctx['user']->id,is_array($snapshot)?$snapshot:[]);
                header('Cache-Control: private, no-store');$this->render('relatorios/imprimir',$data+['report'=>$result]);return;
            }
            $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$input=$post?$_POST:$_GET;
            $type=$input['relatorio']??'';if(!is_string($type)||($type!==''&&!isset($form['catalog'][$type])))throw new \DomainException('Selecione um relatório disponível para seu acesso.');
            if(!$post){DadosInsumo::fields($input,['relatorio']);$this->render('relatorios/index',$data+$form+['selected'=>$type,'input'=>[],'report'=>null]);return;}
            unset($input['_csrf'],$input['relatorio']);$format=$input['formato']??'CSV';unset($input['formato']);
            if(!is_string($format)||!in_array($format,['CSV','XLSX'],true))throw new \InvalidArgumentException('Selecione CSV ou XLSX.');
            $result=$s->emit($ctx['user']->id,$type,$input,$mode==='exportar'?'EXPORTACAO':'TELA',$format);
            header('Cache-Control: private, no-store');
            if($mode==='exportar'){
                header('Content-Type: '.($format==='CSV'?'text/csv; charset=utf-8':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
                header('Content-Disposition: attachment; filename="cogran-relatorio-'.strtolower($type).'.'.strtolower($format).'"');header('X-Content-Type-Options: nosniff');echo $result['bytes'];return;
            }
            $_SESSION['m8_report']=$result;
            $this->render('relatorios/index',$data+$form+['selected'=>$type,'input'=>$result['filters'],'report'=>$result]);
        }catch(\Throwable $e){
            $status=$e instanceof \DomainException?403:($e instanceof \InvalidArgumentException?422:500);
            if($status===500)error_log('COGRAN M8: falha interna ('.get_class($e).').');http_response_code($status);
            $this->render('relatorios/erro',$data+['message'=>$status===500?'Não foi possível emitir o relatório. Tente novamente ou consulte o responsável.':$e->getMessage()]);
        }
    }
}
