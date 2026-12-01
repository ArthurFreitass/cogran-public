<?php
declare(strict_types=1);
namespace Cogran\Controllers;
use Cogran\Core\Response;
use Cogran\Services\{HistoricoMovimentacaoService,DadosMovimentacao};
final class HistoricoMovimentacaoController extends M2Controller
{
    public function handle(bool $detail=false): void
    {
        if(!($ctx=$this->guard('consultar_historico_movimentacoes','PROPRIAS')))return;
        try{
            $s=new HistoricoMovimentacaoService($this->connection(),$this->policy);$actor=$ctx['user']->id;
            $data=$detail?$s->detail($actor,DadosMovimentacao::id($_GET['id']??null)):$s->search($actor,$_GET);
            $this->render($detail?'movimentacoes/historico-detalhe':'movimentacoes/historico',$ctx+['title'=>$detail?'Detalhe da movimentação':'Histórico de movimentações','m2Section'=>'/movimentacoes/historico']+$data);
        }catch(\DomainException $e){Response::error('Consulta não autorizada.',403);}
        catch(\OutOfBoundsException $e){Response::error($e->getMessage(),404);}
        catch(\InvalidArgumentException $e){Response::error($e->getMessage(),422);}
    }
}
