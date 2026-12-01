<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Services\{AuditoriaService,DadosInsumo};

final class AuditoriaController extends M4Controller
{
    public function handle(string $mode='index'): void
    {
        if(!($ctx=$this->context(['consultar_trilha_auditoria'],'PARAMETROS')))return;
        $base=$ctx+['title'=>'Central de auditoria','m2Section'=>'/auditoria','m9Page'=>true,'m7Page'=>true];
        try{
            $s=new AuditoriaService($this->connection(),$this->policy);$actor=$ctx['user']->id;
            if($mode==='exportar'){$in=$_POST;unset($in['_csrf']);$format=DadosInsumo::text($in,'formato',4,true);unset($in['formato']);$out=$s->export($actor,$in,$format);header('Content-Type: '.($format==='CSV'?'text/csv; charset=utf-8':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));header('Content-Disposition: attachment; filename="cogran-auditoria.'.strtolower($format).'"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');echo $out['bytes'];return;}
            if($mode==='detalhes'){DadosInsumo::fields($_GET,['id']);$this->render('auditoria/detalhes',$base+$s->detail($actor,$this->id()));return;}
            $this->render('auditoria/index',$base+$s->listing($actor,$_GET));
        }catch(\Throwable $e){$status=$e instanceof \InvalidArgumentException?422:($e instanceof \DomainException?403:($e instanceof \OutOfBoundsException?404:($e instanceof \RuntimeException&&$e->getCode()===503?503:500)));if($status===500)error_log('COGRAN M9: falha na consulta de auditoria ('.get_class($e).').');http_response_code($status);$this->render('administracao/erro',$base+['message'=>$status===500?'Não foi possível consultar os eventos. Tente novamente ou informe o responsável.':$e->getMessage(),'back'=>'/auditoria']);}
    }
}
