<?php
declare(strict_types=1);
namespace Cogran\Services;
use PDO;
use Cogran\Repositories\{AuditoriaRepository,EntradaInicialRepository};

/** Componente interno RF008; não implementa as operações gerais RF016–RF023. */
final class EntradaInicialService
{
    public function __construct(private PDO $pdo) {}
    public function register(int $id,int $actor,string $quantity,string $cost,int $precision,string $now): int
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('A entrada inicial exige a transação do cadastro.');
        $quantity=DadosInsumo::decimal($quantity,$precision);
        if($quantity==='0.0000')throw new \InvalidArgumentException('A entrada deve ter quantidade positiva.');
        $repo=new EntradaInicialRepository($this->pdo);
        if(!$repo->lockNewItem($id))throw new ConflitoEdicaoException('O insumo já possui movimentação; não repita o saldo inicial.');
        $type=$repo->type();
        if($type===null)throw new \InvalidArgumentException('Catálogo ENTRADA indisponível. Solicite revisão autorizada; nada foi cadastrado.');
        $reasons=$repo->reasons($type);
        if(count($reasons)!==1)throw new \InvalidArgumentException('É necessário um único motivo ativo Saldo inicial para ENTRADA. Nada foi cadastrado.');
        $quantity=SaldoEstoqueService::after('0.0000',$quantity,1);
        $movement=$repo->insert($id,$actor,$type,(int)$reasons[0],$quantity,$cost,$now);
        (new AuditoriaRepository($this->pdo))->domainChanged($actor,$movement,'ENTRADA_INICIAL_CRIADA','movimentacao',null,['insumo_id'=>$id,'tipo_movimentacao_id'=>(int)$type,'motivo_movimentacao_id'=>(int)$reasons[0],'quantidade'=>$quantity,'saldo_anterior'=>'0.0000','saldo_posterior'=>$quantity],$now);
        return $movement;
    }
}
