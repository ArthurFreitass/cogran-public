<?php
declare(strict_types=1);
namespace Cogran\Repositories;
use PDO;
use Cogran\Services\EstruturaConsumoPendenteException;

final class ConsumoRepository
{
    public function __construct(private PDO $pdo) {}
    public function rows(string $sql,array $args=[]): array {$s=$this->pdo->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);}
    public function execute(string $sql,array $args=[]): void {$s=$this->pdo->prepare($sql);$s->execute($args);}
    public function insert(string $table,array $data): int
    {
        if(!in_array($table,['lote_producao','registro_producao','parametro_consumo','parametro_consumo_faixa','calculo_consumo','consumo_efetivo'],true))throw new \LogicException('Tabela fora do domínio M5.');
        foreach(array_keys($data) as $key)if(!preg_match('/\A[a-z_]+\z/',$key))throw new \LogicException('Campo inválido.');
        $this->execute('INSERT INTO '.$table.'('.implode(',',array_keys($data)).') VALUES('.implode(',',array_fill(0,count($data),'?')).')',array_values($data));return (int)$this->pdo->lastInsertId();
    }
    public function assertSchema(): void
    {
        try{$this->rows('SELECT registro_anterior_id,motivo_correcao,politica_snapshot,pendencias_calculo FROM registro_producao WHERE 1=0');$this->rows('SELECT fotografia FROM calculo_consumo WHERE 1=0');$this->rows('SELECT fotografia FROM consumo_efetivo WHERE 1=0');
            if($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'){$triggers=$this->rows("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN('trg_calculo_update','trg_m5_producao_update','trg_m5_producao_delete','trg_m5_parametro_update','trg_m5_parametro_delete','trg_m5_faixa_update','trg_m5_faixa_delete','trg_m5_efetivo_update','trg_m5_efetivo_delete')");if(count($triggers)!==9)throw new EstruturaConsumoPendenteException('Proteções SQL do M5 ainda não instaladas.');}}
        catch(\PDOException $e){throw new EstruturaConsumoPendenteException('M5 aguarda implantação manual da extensão revisada. Nenhuma migração automática foi executada.');}
    }
    public function production(int $id,bool $lock=false): array
    {
        $r=$this->rows('SELECT r.*,l.identificacao FROM registro_producao r JOIN lote_producao l ON l.id=r.lote_producao_id WHERE r.id=?'.($lock?' FOR UPDATE':''),[$id]);if(!$r)throw new \OutOfBoundsException('Produção não encontrada.');return $r[0];
    }
    public function productions(): array {return $this->rows('SELECT r.*,l.identificacao FROM registro_producao r JOIN lote_producao l ON l.id=r.lote_producao_id ORDER BY r.id DESC LIMIT 200');}
    public function markProductionConfirmed(int $id,int $actor,string $now,string $pending): int
    {
        $s=$this->pdo->prepare("UPDATE registro_producao SET situacao='CONFIRMADO',confirmado_por_id=?,confirmado_em=?,pendencias_calculo=? WHERE id=? AND situacao='REGISTRADO' AND confirmado_por_id IS NULL AND confirmado_em IS NULL");
        $s->execute([$actor,$now,$pending,$id]);
        return $s->rowCount();
    }
    public function items(): array {return $this->rows('SELECT i.id,i.codigo,i.nome,u.sigla,u.casas_decimais FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE i.ativo=1 AND u.ativo=1 ORDER BY i.id');}
    /** RF034: vínculo produtivo explícito pelo histórico RF033, independente da vigência atual.
     * Um vínculo com lacuna/expiração continua elegível e deve gerar pendência RN047.
     * Categoria e ausência de parâmetro vigente não são critérios de exclusão.
     */
    public function productionItems(): array
    {
        return $this->rows('SELECT i.id,i.codigo,i.nome,u.sigla,u.casas_decimais FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE i.ativo=1 AND u.ativo=1 AND EXISTS(SELECT 1 FROM parametro_consumo p WHERE p.insumo_id=i.id) ORDER BY i.id');
    }
    public function item(int $id,bool $active=true): array {$rows=$active?$this->items():$this->rows('SELECT i.id,i.codigo,i.nome,u.sigla,u.casas_decimais FROM insumo i JOIN unidade_medida u ON u.id=i.unidade_medida_id WHERE i.id=?',[$id]);foreach($rows as $i)if((int)$i['id']===$id)return $i;throw new \InvalidArgumentException('Insumo/unidade indisponível.');}
    public function parameters(int $item): array {return $this->rows('SELECT p.*,m.codigo modelo FROM parametro_consumo p JOIN modelo_consumo m ON m.id=p.modelo_consumo_id WHERE p.insumo_id=? ORDER BY p.vigencia_inicio,p.id',[$item]);}
    public function parameter(int $id): array {$r=$this->rows('SELECT p.*,m.codigo modelo FROM parametro_consumo p JOIN modelo_consumo m ON m.id=p.modelo_consumo_id WHERE p.id=?',[$id]);if(!$r)throw new \OutOfBoundsException('Parâmetro não encontrado.');$p=$r[0];$p['faixas']=$this->rows('SELECT peso_medio_min,peso_medio_max,fator FROM parametro_consumo_faixa WHERE parametro_consumo_id=? ORDER BY peso_medio_min,id',[$id]);return $p;}
    public function current(int $item,string $date): ?array {$r=$this->rows('SELECT id FROM parametro_consumo WHERE insumo_id=? AND vigencia_inicio<=? AND (vigencia_fim IS NULL OR vigencia_fim>=?) ORDER BY id FOR UPDATE',[$item,$date,$date]);if(count($r)>1)throw new \InvalidArgumentException('Vigências sobrepostas: revisão autorizada necessária.');return $r?$this->parameter((int)$r[0]['id']):null;}
    public function calculations(int $production): array {return $this->rows('SELECT * FROM calculo_consumo WHERE registro_producao_id=? ORDER BY insumo_id,versao,id',[$production]);}
    public function events(int $id): array {return $this->rows("SELECT id,usuario_id,acao,data_hora_utc,valores_anteriores,valores_posteriores FROM auditoria WHERE entidade='registro_producao' AND entidade_id=? ORDER BY data_hora_utc,id",[(string)$id]);}
}
