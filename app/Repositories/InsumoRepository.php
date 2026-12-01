<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;

final class InsumoRepository
{
    public function __construct(private PDO $pdo) {}
    public function codeExists(string $code): bool
    {
        $s=$this->pdo->prepare('SELECT id FROM insumo WHERE codigo=?');$s->execute([$code]);return $s->fetchColumn()!==false;
    }
    public function names(): array{return $this->pdo->query('SELECT id,codigo,nome FROM insumo ORDER BY id')->fetchAll();}
    public function create(array $d,string $now): int
    {
        $this->pdo->prepare('INSERT INTO insumo(codigo,nome,descricao,categoria_id,unidade_medida_id,ativo,criado_em) VALUES(?,?,?,?,?,1,?)')->execute([$d['codigo'],$d['nome'],$d['descricao'],$d['categoria_id'],$d['unidade_medida_id'],$now]);return (int)$this->pdo->lastInsertId();
    }
    public function cost(int $id,string $value,int $actor,string $date): int
    {
        $this->pdo->prepare('INSERT INTO insumo_custo(insumo_id,custo_unitario,vigencia_inicio,vigencia_fim,usuario_id) VALUES(?,?,?,NULL,?)')->execute([$id,$value,$date,$actor]);return (int)$this->pdo->lastInsertId();
    }
    public function parameters(int $id,array $d,int $actor,string $date): int
    {
        $this->pdo->prepare('INSERT INTO insumo_parametro_reposicao(insumo_id,estoque_minimo,dias_seguranca,prazo_reposicao_dias,janela_analise_dias,vigencia_inicio,vigencia_fim,usuario_id) VALUES(?,?,?,?,?,?,NULL,?)')->execute([$id,$d['estoque_minimo'],$d['dias_seguranca'],$d['prazo_reposicao_dias'],$d['janela_analise_dias'],$date,$actor]);return (int)$this->pdo->lastInsertId();
    }
    public function page(int $page): array
    {
        $total=(int)$this->pdo->query('SELECT COUNT(*) FROM insumo')->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
        $items=$this->pdo->query('SELECT i.id,i.codigo,i.nome,i.ativo,c.nome categoria,u.sigla FROM insumo i JOIN categoria c ON c.id=i.categoria_id JOIN unidade_medida u ON u.id=i.unidade_medida_id ORDER BY i.id DESC LIMIT 20 OFFSET '.(($page-1)*20))->fetchAll();return compact('items','total','pages','page');
    }
}
