<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
use Cogran\Services\SaldoEstoqueService;

final class MovimentacaoRepository
{
    public function __construct(private PDO $pdo) {}
    public function activeItems(): array
    {
        return $this->pdo->query('SELECT i.id,i.codigo,i.nome,u.sigla FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE i.ativo=1 AND u.ativo=1 ORDER BY i.nome,i.id')->fetchAll();
    }
    public function state(int $id): array
    {
        $s=$this->pdo->prepare('SELECT id,codigo,nome,unidade_medida_id,ativo FROM insumo WHERE id=? FOR UPDATE');$s->execute([$id]);$item=$s->fetch();
        if(!$item)throw new \OutOfBoundsException('Insumo não encontrado.');
        $s=$this->pdo->prepare('SELECT id,sigla,casas_decimais,ativo FROM unidade_medida WHERE id=? FOR UPDATE');$s->execute([$item['unidade_medida_id']]);$unit=$s->fetch();
        if(!$unit)throw new \InvalidArgumentException('Unidade de medida indisponível.');
        // Leitura corrente das linhas após lock; não usar snapshot anterior de SUM.
        $s=$this->pdo->prepare('SELECT id,sinal,quantidade,situacao FROM movimentacao WHERE insumo_id=? ORDER BY id FOR UPDATE');$s->execute([$id]);$rows=$s->fetchAll();
        return ['item'=>$item,'unit'=>$unit,'saldo'=>SaldoEstoqueService::sum($rows),'ultimo_id'=>$rows?(int)end($rows)['id']:0];
    }
    public function duplicate(int $item,string $document): bool
    {
        $s=$this->pdo->prepare("SELECT m.id FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.insumo_id=? AND m.documento_referencia=? AND t.codigo='ENTRADA' AND m.eh_estorno=0 AND m.situacao='CONFIRMADA' LIMIT 1 FOR UPDATE");
        $s->execute([$item,$document]);return $s->fetchColumn()!==false;
    }
    public function insert(array $d): int
    {
        \Cogran\Services\LoteImportacao::assertWritable($this->pdo);
        $adjustment=isset($d['solicitacao_ajuste_id']);
        $calculation=isset($d['calculo_consumo_id']);
        $import=\Cogran\Services\LoteImportacao::id($this->pdo);
        if($import!==null){
            if($adjustment||$calculation)throw new \LogicException('Importação não gera ajuste nem consumo estimado.');
            $columns='insumo_id,tipo_movimentacao_id,motivo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,documento_referencia,fornecedor,custo_unitario,justificativa,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior,movimentacao_referencia_id,importacao_id';
            $args=[$d['insumo_id'],$d['tipo_id'],$d['motivo_id']??null,$d['quantidade'],$d['sinal']??1,$d['ocorrencia'],$d['registro'],$d['usuario_id'],$d['documento'],$d['fornecedor'],$d['custo'],$d['justificativa']??null,'IMPORTACAO',$d['estorno']??0,'CONFIRMADA',$d['saldo_anterior'],$d['saldo_posterior'],$d['referencia']??null,$import];
            $s=$this->pdo->prepare('INSERT INTO movimentacao('.$columns.') VALUES('.implode(',',array_fill(0,count($args),'?')).')');$s->execute($args);$id=(int)$this->pdo->lastInsertId();\Cogran\Services\AlertaService::afterMovement($this->pdo,(int)$d['insumo_id']);return $id;
        }
        if($calculation&&$adjustment)throw new \LogicException('Movimento não pode ter duas origens de domínio.');
        $s=$this->pdo->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,motivo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,documento_referencia,fornecedor,custo_unitario,justificativa,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior,movimentacao_referencia_id".($adjustment?',solicitacao_ajuste_id':'').($calculation?',calculo_consumo_id':'').") VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,'CONFIRMADA',?,?,?".(($adjustment||$calculation)?',?':'').")");
        $args=[$d['insumo_id'],$d['tipo_id'],$d['motivo_id']??null,$d['quantidade'],$d['sinal']??1,$d['ocorrencia'],$d['registro'],$d['usuario_id'],$d['documento'],$d['fornecedor'],$d['custo'],$d['justificativa']??null,$adjustment?'AJUSTE':($calculation?'CALCULO':'MANUAL'),$d['estorno']??0,$d['saldo_anterior'],$d['saldo_posterior'],$d['referencia']??null];
        if($adjustment)$args[]=$d['solicitacao_ajuste_id'];if($calculation)$args[]=$d['calculo_consumo_id'];$s->execute($args);$id=(int)$this->pdo->lastInsertId();\Cogran\Services\AlertaService::afterMovement($this->pdo,(int)$d['insumo_id']);return $id;
    }
    public function exitCatalog(): array
    {
        return $this->catalog('SAIDA');
    }
    public function catalog(string $kind): array
    {
        if(!in_array($kind,['SAIDA','PERDA','CONSUMO','DEVOLUCAO'],true))throw new \InvalidArgumentException('Tipo inválido.');
        $s=$this->pdo->prepare('SELECT id,codigo,ativo,efeito_saldo FROM tipo_movimentacao WHERE codigo=? FOR UPDATE');$s->execute([$kind]);$type=$s->fetch();
        if(!$type||!(int)$type['ativo']||$type['efeito_saldo']!==($kind==='DEVOLUCAO'?'POSITIVO':'NEGATIVO'))return ['type'=>null,'reasons'=>[]];
        $s=$this->pdo->prepare('SELECT id,tipo_movimentacao_id,nome,ativo FROM motivo_movimentacao WHERE tipo_movimentacao_id=? AND ativo=1 ORDER BY id FOR UPDATE');$s->execute([$type['id']]);
        return ['type'=>$type,'reasons'=>$s->fetchAll()];
    }
    public function source(int $id,bool $lock=false): ?array
    {
        $s=$this->pdo->prepare('SELECT m.*,t.codigo tipo FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.id=?'.($lock?' FOR UPDATE':''));$s->execute([$id]);return $s->fetch()?:null;
    }
    public function returns(int $id): array
    {
        $s=$this->pdo->prepare("SELECT m.id,m.quantidade FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.movimentacao_referencia_id=? AND t.codigo='DEVOLUCAO' AND m.eh_estorno=0 AND m.situacao='CONFIRMADA' ORDER BY m.id FOR UPDATE");$s->execute([$id]);return $s->fetchAll();
    }
    public function returnedScaled(array $rows): string
    {
        $sum='0';foreach($rows as $r)$sum=\Cogran\Services\DecimalEstoque::add($sum,\Cogran\Services\DecimalEstoque::scaled((string)$r['quantidade']));return $sum;
    }
    public function markReversed(int $id): void
    {
        $s=$this->pdo->prepare("UPDATE movimentacao SET situacao='ESTORNADA' WHERE id=? AND situacao='CONFIRMADA' AND eh_estorno=0");$s->execute([$id]);if($s->rowCount()!==1)throw new \RuntimeException('Estado concorrente da movimentação.');
    }
    public function similarExits(int $item,int $type,string $quantity,string $start,string $end): array
    {
        $s=$this->pdo->prepare("SELECT id FROM movimentacao WHERE insumo_id=? AND tipo_movimentacao_id=? AND CAST(quantidade AS DECIMAL(15,4))=CAST(? AS DECIMAL(15,4)) AND situacao='CONFIRMADA' AND eh_estorno=0 AND data_hora_registro>=? AND data_hora_registro<=? ORDER BY id FOR UPDATE");$s->execute([$item,$type,$quantity,$start,$end]);return array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
    }
    public function detail(int $id,bool $money): ?array
    {
        $s=$this->pdo->prepare("SELECT m.id,m.insumo_id,m.quantidade,m.sinal,m.data_hora_ocorrencia,m.data_hora_registro,m.usuario_id,m.documento_referencia,m.fornecedor,m.saldo_anterior,m.saldo_posterior,m.situacao,m.origem_registro,m.motivo_movimentacao_id,m.justificativa,t.codigo tipo,mm.nome motivo,i.codigo,i.nome,u.sigla".($money?',m.custo_unitario':'')." FROM movimentacao m JOIN insumo i ON i.id=m.insumo_id JOIN unidade_medida u ON u.id=i.unidade_medida_id JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id LEFT JOIN motivo_movimentacao mm ON mm.id=m.motivo_movimentacao_id WHERE m.id=? AND t.codigo IN('ENTRADA','SAIDA') AND m.eh_estorno=0");
        $s->execute([$id]);return $s->fetch()?:null;
    }
}
