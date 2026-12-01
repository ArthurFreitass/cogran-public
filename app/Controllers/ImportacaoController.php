<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Services\{ImportacaoService,ArquivoImportacaoStore,ModeloImportacao,PlanilhaService,ExportacaoService,DadosInsumo};
use Cogran\Middleware\CsrfMiddleware;

final class ImportacaoController extends M4Controller
{
    protected ?string $importDirectory=null;
    protected function render(string $view,array $data): void
    {
        if($view==='inventarios/erro'){$view='arquivos/erro';$data['title']='Importação e exportação';$data['m2Section']='/arquivos';}parent::render($view,$data);
    }
    private function service(array $limits): ImportacaoService
    {
        $directory=$this->importDirectory??(\Cogran\Core\LocalDemo::enabled()?\Cogran\Core\LocalDemo::privateDirectory('imports'):dirname(__DIR__,2).'/storage/importacoes/temporarios');
        return new ImportacaoService($this->connection(),$this->policy,new ArquivoImportacaoStore($directory,$limits),$limits);
    }
    private function download(string $bytes,string $format,string $name): void
    {
        header('Content-Type: '.($format==='CSV'?'text/csv; charset=utf-8':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
        header('Content-Disposition: attachment; filename="'.$name.'.'.strtolower($format).'"');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');echo $bytes;
    }
    public function handle(string $mode='index'): void
    {
        $history=in_array($mode,['historico','detalhes','erros'],true);$codes=$history?['importar_arquivos','consultar_trilha_auditoria']:(in_array($mode,['index','exportar'],true)?['importar_arquivos','exportar_dados','consultar_trilha_auditoria']:['importar_arquivos']);
        if(!($ctx=$this->context($codes,$history?'IMPORTACOES':'CONSUMO')))return;
        try{
            $actor=$ctx['user']->id;$key=CsrfMiddleware::token();$limits=require dirname(__DIR__,2).'/config/importacoes.php';if(!in_array($mode,['modelo','exportar'],true))$limits=\Cogran\Services\ParametroGlobalRuntime::imports($this->connection(),$limits);$post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';$data=$ctx+['title'=>'Importação e exportação','m2Section'=>'/arquivos','limits'=>$limits,'catalog'=>ModeloImportacao::catalog(),'dictionary'=>ModeloImportacao::dictionary(),'mode'=>$mode];
            if($mode==='modelo'){$type=DadosInsumo::text($_GET,'tipo',30,true);$model=ModeloImportacao::get($type);$format=DadosInsumo::text($_GET,'formato',4,true);$dictionary=[['Coluna','Instrução']];foreach($model['colunas'] as $column)$dictionary[]=[$column,$data['dictionary'][$column]];
                $bytes=(new PlanilhaService($limits))->write($format,['Dados'=>[$model['colunas'],$model['exemplo']],'Dicionario'=>$dictionary,'Instrucoes'=>[['Modelo técnico provisório','tecnico-v1; D06/D07 pendentes do PCP'],['Exemplo sintético','Substitua os exemplos. Não contém dados oficiais.'],['CSV','UTF-8, separador; ou vírgula, decimal vírgula/ponto. Cabeçalho exato.'],['Datas','Texto ISO; ocorrência em Brasília. Não use datas numéricas do Excel.']]]);$this->download($bytes,$format,'modelo-'.$type.'-tecnico-v1');return;}
            if($mode==='exportar'){
                if(!$post){$source=is_string($_GET['conjunto']??null)?$_GET['conjunto']:'ESTOQUE';ExportacaoService::filters($source);$this->render('arquivos/exportar',$data+['source'=>$source,'sources'=>ExportacaoService::sources(),'filters'=>ExportacaoService::filters($source)]);return;}
                $source=DadosInsumo::text($_POST,'conjunto',30,true);$format=DadosInsumo::text($_POST,'formato',4,true);$input=$_POST;unset($input['_csrf'],$input['conjunto'],$input['formato']);$out=(new ExportacaoService($this->connection(),$this->policy,$limits))->download($actor,$source,$format,$input,$key);$this->download($out['bytes'],$format,'cogran-'.$source);return;
            }
            if($mode==='index'){$this->render('arquivos/index',$data);return;}
            $s=$this->service($limits);
            if($mode==='importar'){
                if(!$post){$this->render('arquivos/importar',$data);return;}
                DadosInsumo::fields($_POST,['_csrf','tipo']);$upload=$_FILES['arquivo']??[];
                if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name'])){$message='Upload não recebido. Confira também os limites upload_max_filesize/post_max_size do PHP.';$s->rejectedUpload($actor,is_string($_POST['tipo']??null)?$_POST['tipo']:'NAO_RECEBIDO',is_string($upload['name']??null)?$upload['name']:'Arquivo não recebido',$message);throw new \InvalidArgumentException($message);}
                $p=$s->preview($actor,DadosInsumo::text($_POST,'tipo',30,true),$upload['tmp_name'],(string)$upload['name'],$key);$_SESSION['m6_ticket']=$p['ticket'];header('Location: '.$this->basePath.'/arquivos/previa',true,303);return;
            }
            if($mode==='previa'){$ticket=is_string($_SESSION['m6_ticket']??null)?$_SESSION['m6_ticket']:'';$p=$s->view($actor,$ticket,$key);$this->render('arquivos/previa',$data+$p);return;}
            if($mode==='confirmar'||$mode==='cancelar'){
                if(!$post)throw new \InvalidArgumentException('Utilize o formulário da prévia.');$input=$_POST;unset($input['_csrf']);$ticket=DadosInsumo::text($input,'ticket',48,true);unset($input['ticket']);
                if($mode==='cancelar'){DadosInsumo::fields($input,[]);$id=$s->cancel($actor,$ticket,$key);}else $id=$s->confirm($actor,$ticket,$key,$input);
                header('Location: '.$this->basePath.'/arquivos/detalhes?id='.$id,true,303);return;
            }
            if($mode==='historico'){$this->render('arquivos/historico',$data+$s->history($actor,$_GET));return;}
            $detail=$s->detail($actor,$this->id());
            if($mode==='erros'){$rows=[['linha','coluna','motivo','severidade']];foreach($detail['erros'] as $error)$rows[]=array_values($error);$this->download((new PlanilhaService($limits))->write('CSV',['Erros'=>$rows]),'CSV','erros-importacao-'.$this->id());return;}
            $this->render('arquivos/detalhes',$data+$detail);
        }catch(\Throwable $e){if($e instanceof \RuntimeException&&$e->getCode()===503){http_response_code(503);$this->render('arquivos/erro',$ctx+['title'=>'Importação e exportação','message'=>$e->getMessage(),'m2Section'=>'/arquivos']);return;}$this->failure($ctx,$e);}
    }
}
