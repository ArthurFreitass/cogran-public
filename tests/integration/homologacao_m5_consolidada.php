<?php
declare(strict_types=1);
/** Massa inteiramente sintética; nenhum dump, credencial ou registro do principal é carregado. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../support/mariadb_m4.php';

use Cogran\Services\{ProducaoService,ParametroConsumoService,MovimentacaoService,ConsumoService,ConflitoEdicaoException};

$p = null;
$checks = [];
$failed = 0;
$check = static function (string $rf, bool $ok, string $why) use (&$checks): void {
    if (!$ok) { throw new RuntimeException($rf . ': ' . $why); }
    $checks[$rf] = ($checks[$rf] ?? 0) + 1;
};
$reject = static function (string $rf, callable $operation, string $class) use ($check): void {
    try { $operation(); } catch (Throwable $e) {
        $check($rf, $e instanceof $class, 'Exceção esperada ' . $class . ', recebida ' . get_class($e));
        return;
    }
    throw new RuntimeException($rf . ': operação indevida aceita');
};
try {
    // O guard rejeita porta 3306/ausência de argumentos ANTES de conectar; confere datadir e versão.
    $options = getopt('', ['port:', 'datadir:']);
    $p = m4Sandbox($options, false);
    $p->exec("SET SESSION sql_mode='NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
    $root = dirname(__DIR__, 2);
    instalarBancoIsolado($p,'cogran_m4_teste');
    $check('Isolamento', $p->query('SELECT DATABASE()')->fetchColumn() === 'cogran_m4_teste', 'Base sintética exclusiva');
    echo 'MariaDB: ' . $p->query('SELECT VERSION()')->fetchColumn() . '; porta ' . (int)$options['port'] . "; massa sintética.\n";
    $policy = require $root . '/config/auth.php';
    $key = bin2hex(random_bytes(24));
    $actors = [];
    foreach (['Administrador','Gestor de PCP','Supervisor de Producao','Visualizador/Auditor','Operador de Estoque'] as $role) {
        $q = $p->prepare('SELECT id FROM cargo WHERE nome=?'); $q->execute([$role]);
        $roleId = $q->fetchColumn();
        if ($roleId === false) { throw new RuntimeException('Perfil sintético ausente'); }
        $p->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,?,1,0,UTC_TIMESTAMP())')
            ->execute(['Pessoa sintética M5','m5-consolidado-' . count($actors),password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),$roleId]);
        $actors[] = (int)$p->lastInsertId();
    }
    [$admin,$manager,$supervisor,$auditor,$operator] = $actors;
    $p->exec("INSERT INTO categoria(nome,ativo) VALUES('Categoria sintética M5 consolidado',1)");
    $category = (int)$p->lastInsertId();
    $p->exec("INSERT INTO unidade_medida(sigla,nome,casas_decimais,ativo) VALUES('TST','Unidade sintética de teste',2,1)");
    $unit = (int)$p->lastInsertId();
    $items = [];
    foreach (['M2TEST001','M2HOMZERO01'] as $code) {
        $p->prepare('INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES(?,?,?,?,1,UTC_TIMESTAMP())')
            ->execute([$code,'Material sintético — ' . $code,$category,$unit]);
        $items[$code] = (int)$p->lastInsertId();
    }
    $extra = $items['M2TEST001']; $main = $items['M2HOMZERO01'];
    $production = new ProducaoService($p, $policy);
    $parameters = new ParametroConsumoService($p, $policy);
    $movements = new MovimentacaoService($p, $policy);
    $consumption = new ConsumoService($p, $policy);
    $entry = static function (int $item, string $quantity, string $document) use ($movements,$admin,$key): void {
        $f = $movements->form($admin, $item, $key);
        $movements->entry($admin, ['_versao'=>$f['version'],'confirmar'=>'1','insumo_id'=>(string)$item,
            'quantidade'=>$quantity,'ocorrencia'=>$f['localNow'],'documento'=>$document], $key);
    };
    $balance = static function (int $item) use ($p): string {
        $s = $p->prepare("SELECT CAST(COALESCE(SUM(sinal*quantidade),0) AS DECIMAL(15,4)) FROM movimentacao WHERE insumo_id=? AND situacao IN('CONFIRMADA','ESTORNADA')");
        $s->execute([$item]); return (string)$s->fetchColumn();
    };
    $snapshot = static function () use ($p): array {
        $out = [];
        foreach (['lote_producao','registro_producao','parametro_consumo','parametro_consumo_faixa','calculo_consumo','consumo_efetivo','movimentacao','auditoria'] as $table) {
            $out[$table] = $p->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
        }
        return $out;
    };
    $parameter = static function (int $item, array $changes = []) use ($parameters,$admin,$key): int {
        return $parameters->save($admin, $item, array_replace(['_versao'=>$parameters->form($admin,$item,$key)['version'],
            'modelo'=>'A','fator'=>'0.01','unidade_fator'=>'TST','vigencia_inicio'=>'2026-11-21',
            'motivo_alteracao'=>'Configuração exclusivamente sintética','confirmar'=>'1'], $changes), $key);
    };
    $productionInput = static function (array $changes = []) use ($production,$admin,$key): array {
        return array_replace(['_versao'=>$production->form($admin,$key)['version'],'identificacao'=>'M5HOMLOTE01',
            'data_processamento'=>'2026-11-21','quantidade_aves'=>'100','peso_medio'=>'2.500','peso_total'=>'250.000',
            'base_peso'=>'PROCESSADO','tolerancia_peso_percentual'=>'0','observacao'=>'Reprodução sintética; não é dado real'], $changes);
    };
    $reanalyze = static function (int $id) use ($production,$manager,$key): array {
        $f = $production->detail($manager,$id,$key);
        return $production->reanalyze($manager,$id,['_versao'=>$f['reanalysisVersion'],'confirmar'=>'1'],$key);
    };
    $entry($extra,'12.50','BASE-EXTRA-SINTETICA');
    // Etapa negativa com 0,50; reposição posterior levará ao cenário exato de saldo3,50.
    $entry($main,'0.50','BASE-PRINCIPAL-SINTETICA');
    $first = $production->save($admin,$productionInput(),$key);
    $f = $production->detail($manager,$first,$key);
    $check('RF034', $production->confirm($manager,$first,['_versao'=>$f['version'],'confirmar'=>'1'],$key)['pending'], 'Versão1 confirmada sem parâmetros permanece pendente');
    $old = $production->detail($admin,$first,$key)['production'];
    $second = $production->save($admin,$productionInput(['_versao'=>$production->detail($admin,$first,$key)['correctionVersion'],
        'quantidade_aves'=>'101','motivo_correcao'=>'Correção exclusivamente sintética']),$key,$first);
    $f = $production->detail($manager,$second,$key);
    $check('RF034', $production->confirm($manager,$second,['_versao'=>$f['version'],'confirmar'=>'1'],$key)['pending'], 'Versão2 confirmada antes da configuração');
    $confirmed = $production->detail($manager,$second,$key)['production'];
    $check('RF034', (int)$confirmed['versao'] === 2 && (int)$confirmed['quantidade_aves'] === 101 && $confirmed['peso_total'] === '250.000', 'Fotografia informada, sem corrigir peso total para252,500');
    $mainParameter = $parameter($main);
    $future = $parameter($main,['fator'=>'0.02','vigencia_inicio'=>'2026-11-22']);
    $extraParameter = $parameter($extra,['fator'=>'0.03']);
    $futureC = $parameter($main,['modelo'=>'C','vigencia_inicio'=>'2026-11-23','faixas'=>[
        ['min'=>'0','max'=>'2.5','fator'=>'0.01'],['min'=>'2.5','max'=>'3','fator'=>'0.02'],['min'=>'3','max'=>'','fator'=>'0.03']]]);
    $book = $p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
    $check('RF034', $reanalyze($second)['pending'], 'D16 impede lote por um único insumo insuficiente');
    $check('RF034', $p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll() === $book, 'Nenhuma baixa parcial, inclusive do insumo suficiente');
    $pending = $p->query('SELECT * FROM calculo_consumo ORDER BY insumo_id')->fetchAll();
    $check('RF034', count($pending) === 2 && array_column($pending,'situacao') === ['PENDENTE_ANALISE','PENDENTE_ANALISE'], 'Dois cálculos pendentes e rastreáveis');
    $check('RF034', $balance($extra) === '12.5000' && $balance($main) === '0.5000', 'Saldos preservados na insuficiência');
    $entry($main,'3.00','REPOSICAO-SINTETICA-D16');
    $check('RF034', $balance($main) === '3.5000' && (int)$p->query("SELECT COUNT(*) FROM movimentacao WHERE calculo_consumo_id IS NOT NULL")->fetchColumn() === 0, 'Reposição não baixa automaticamente');
    $before = $snapshot();
    // Falha DEPOIS de inserir a segunda baixa: deve reverter inclusive a primeira.
    $p->exec("CREATE TRIGGER falha_consolidado_m5 BEFORE INSERT ON auditoria FOR EACH ROW BEGIN IF NEW.acao='CONSUMO_REGISTRADO' AND (SELECT COUNT(*) FROM movimentacao WHERE calculo_consumo_id IS NOT NULL)=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintetica na segunda baixa'; END IF; END");
    try {
        try {
            $reanalyze($second);
            throw new RuntimeException('RF034: falha da segunda baixa não foi acionada');
        } catch (PDOException $e) {
            $check('RF034', $e->getCode() === '45000' && strpos((string)($e->errorInfo[2] ?? ''), 'Falha sintetica na segunda baixa') !== false,
                'Atingiu especificamente a falha SQL injetada após a segunda baixa');
        }
    }
    finally { $p->exec('DROP TRIGGER falha_consolidado_m5'); }
    $check('RF034', $snapshot() === $before, 'Rollback integral de duas baixas, cálculos, substituição e auditoria');
    $check('RF034', !$reanalyze($second)['pending'], 'Reanálise explícita conclui com ambos os saldos suficientes');
    $check('RF034', $balance($main) === '2.4900' && $balance($extra) === '9.4700', 'Saldos finais exatos dos dois insumos');
    $calculations = $p->query('SELECT * FROM calculo_consumo ORDER BY insumo_id')->fetchAll();
    $check('RF034', count($calculations) === 2, 'Reutiliza os cálculos pendentes sem criar duplicatas');
    foreach ($calculations as $n=>$c) {
        $isMain = (int)$c['insumo_id'] === $main;
        $photo = json_decode($c['fotografia'],true,32,JSON_THROW_ON_ERROR);
        $check('RF034', $c['resultado'] === ($isMain?'1.0100':'3.0300') && $c['situacao'] === 'GERADO', 'Resultado por insumo');
        $check('RF034', (int)$c['parametro_consumo_id'] === ($isMain?$mainParameter:$extraParameter), 'Vigência21/11; não usa A22/11 nem C23/11');
        $check('RF034', $photo['modelo'] === 'A' && $photo['fator'] === ($isMain?'0.010000':'0.030000') && (int)$photo['producao']['id'] === $second && (int)$photo['producao']['versao'] === 2, 'Snapshot liga modelo, fator, produção e versão');
        $check('RF034', (int)$photo['unidade_id'] === $unit && $photo['unidade'] === 'TST' && (int)$photo['precisao'] === 2 && $photo['politica']['versao'] === 1 && $c['data_hora_calculo'] !== '', 'Unidade, precisão, política e horário');
        $check('RF034', $c['fotografia'] === $pending[$n]['fotografia'] && $c['id'] === $pending[$n]['id'], 'Fotografia e ID pendentes preservados');
        $q = $p->prepare('SELECT m.*,t.codigo tipo FROM movimentacao m JOIN tipo_movimentacao t ON t.id=m.tipo_movimentacao_id WHERE m.calculo_consumo_id=?'); $q->execute([$c['id']]); $m = $q->fetchAll();
        $check('RF034', count($m) === 1 && $m[0]['tipo'] === 'CONSUMO' && $m[0]['origem_registro'] === 'CALCULO' && (int)$m[0]['sinal'] === -1 && $m[0]['quantidade'] === $c['resultado'] && (int)$m[0]['usuario_id'] === $manager, 'Movimento único, quantidade e autoria');
        $q = $p->prepare("SELECT usuario_id,valores_posteriores FROM auditoria WHERE entidade='movimentacao' AND entidade_id=? AND acao='CONSUMO_REGISTRADO'"); $q->execute([(string)$m[0]['id']]); $events = $q->fetchAll();
        $check('RF034', count($events) === 1 && (int)$events[0]['usuario_id'] === $manager && (int)json_decode($events[0]['valores_posteriores'],true)['calculo_consumo_id'] === (int)$c['id'], 'Auditoria do movimento referencia o cálculo');
    }
    $final = $production->detail($manager,$second,$key)['production'];
    $previous = $production->detail($manager,$first,$key)['production'];
    $previous['situacao'] = $old['situacao'];
    $check('RF034', $production->detail($manager,$first,$key)['production']['situacao'] === 'SUBSTITUIDO' && $previous === $old, 'Versão1 somente substituída, sem apagar/alterar seus dados');
    $expected = $confirmed; $expected['pendencias_calculo'] = '[]';
    $check('RF034', $final === $expected, 'Versão2 conserva produção, confirmador e horário originais');
    $q = $p->prepare("SELECT acao,usuario_id FROM auditoria WHERE entidade='registro_producao' AND entidade_id=? ORDER BY id"); $q->execute([(string)$second]); $events = $q->fetchAll();
    $check('RF034', count(array_filter($events,static fn($e)=>$e['acao']==='PRODUCAO_CONFIRMADA' && (int)$e['usuario_id']===$manager)) === 1, 'Uma confirmação independente no histórico');
    $check('RF034', count(array_filter($events,static fn($e)=>$e['acao']==='CONSUMO_REANALISADO' && (int)$e['usuario_id']===$manager)) === 2, 'Uma reanálise pendente e uma concluída; falha revertida');
    $before = $snapshot();
    $reject('RF034',fn()=>$reanalyze($second),ConflitoEdicaoException::class);
    $check('RF034', $snapshot() === $before, 'Repetição não duplica cálculo, movimento ou auditoria');
    echo "RF034 cenário principal: M2HOMZERO01=1,0100/saldo2,4900; M2TEST001=3,0300/saldo9,4700; duas baixas.\n";

    $lot = (int)$final['lote_producao_id'];
    $filter = ['insumo_id'=>(string)$main,'fonte'=>'INFORMADO_DIRETO','data_inicio'=>'2026-11-21','data_fim'=>'2026-11-21','lote_producao_id'=>(string)$lot,'limite_percentual'=>'9','minimo_lotes'=>'2'];
    $missing = $consumption->compare($supervisor,$filter);
    $check('RF036', $missing['estimated'] === '1.0100' && $missing['effective'] === null && $missing['delta'] === null && $missing['percent'] === null, 'Sem efetivo conserva estimado; diferenças não calculáveis');
    $saveEffective = static function (int $item,string $quantity,?int $lotId,array $changes=[]) use ($consumption,$admin,$key): int {
        return $consumption->save($admin,array_replace(['_versao'=>$consumption->form($admin,$key)['version'],'insumo_id'=>(string)$item,
            'fonte'=>'INFORMADO_DIRETO','periodo_inicio'=>'2026-11-21','periodo_fim'=>'2026-11-21','lote_producao_id'=>$lotId===null?'':(string)$lotId,'quantidade'=>$quantity,'confirmar'=>'1'],$changes),$key);
    };
    $stockBefore = $p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll();
    $eid = $saveEffective($main,'1.11',$lot);
    $effective = $p->query('SELECT * FROM consumo_efetivo WHERE id=' . $eid)->fetch();
    $check('RF035', $effective['fonte'] === 'INFORMADO_DIRETO' && $effective['quantidade'] === '1.1100' && (int)$effective['lote_producao_id'] === $lot && (int)$effective['usuario_id'] === $admin, 'Efetivo preserva origem, quantidade, lote e autor');
    $check('RF035', $p->query('SELECT * FROM movimentacao ORDER BY id')->fetchAll() === $stockBefore, 'Registrar efetivo não movimenta estoque');
    $reject('RF035',fn()=>$saveEffective($main,'1.11',$lot),ConflitoEdicaoException::class);
    $reject('RF035',fn()=>$saveEffective($extra,'-1',$lot),InvalidArgumentException::class);
    $reject('RF035',fn()=>$saveEffective($extra,'1',$lot,['fonte'=>'']),InvalidArgumentException::class);
    $reject('RF035',fn()=>$consumption->form($supervisor,$key),DomainException::class);
    $reject('RF036',fn()=>$consumption->compare($operator,$filter),DomainException::class);
    $reject('RF038',fn()=>$consumption->review($auditor,$filter),DomainException::class);
    $before = $snapshot();
    foreach ([$admin,$manager,$supervisor,$auditor] as $actor) {
        $out = $consumption->compare($actor,$filter);
        $check('RF036', $out['estimated'] === '1.0100' && $out['effective'] === '1.1100' && $out['delta'] === '0.1000' && $out['percent'] === '9.9' && $out['highlight'], 'Perfis autorizados e desvio positivo com limite explícito');
    }
    $unavailable = $consumption->compare($admin,array_replace($filter,['peso_min'=>'2','peso_max'=>'3']));
    $check('RF036', $unavailable['effective'] === null && $unavailable['warning'] !== null, 'Filtro por peso sem rateio presumido');
    $outside = $consumption->compare($admin,array_replace($filter,['lote_producao_id'=>'99999']));
    $check('RF036', $outside['estimated'] === null && $outside['effective'] === null && $outside['percent'] === null, 'Filtro de lote não mistura dados de outros lotes');
    $outside = $consumption->compare($admin,array_replace($filter,['data_inicio'=>'2026-11-20','data_fim'=>'2026-11-20']));
    $check('RF036', $outside['estimated'] === null && $outside['effective'] === null, 'Filtro de período sem dados não inventa zero');
    $review = $consumption->review($manager,$filter);
    $check('RF038', $review['currentFactor'] === '0.010000' && $review['implicitFactor'] === '0.010990' && $review['model'] === 'A', 'Fator vigente na data do filtro e implícito por101 aves');
    $check('RF038', $review['lowConfidence'] && $review['lotCount'] === 1 && !$consumption->review($admin,array_replace($filter,['minimo_lotes'=>'1']))['lowConfidence'], 'Confiança usa mínimo informado, sem limiar industrial implícito');
    $history = $parameters->history($auditor,$main)['history'];
    $check('RF037', array_map('intval',array_column($history,'id')) === [$mainParameter,$future,$futureC], 'Histórico em ordem cronológica, não confunde ID com versão');
    $check('RF037', $history[0]['vigencia_fim'] === '2026-11-21' && $history[1]['vigencia_inicio'] === '2026-11-22' && $history[1]['vigencia_fim'] === '2026-11-22' && $history[2]['vigencia_fim'] === null, 'Vigências preservadas');
    $check('RF037', count($history[0]['calculos']) === 1 && (int)$history[0]['calculos'][0]['registro_producao_id'] === $second && $history[1]['calculos'] === [] && $history[2]['calculos'] === [], 'Versão exata vinculada ao consumo; futuras não utilizadas');
    foreach ($history as $row) {
        $check('RF037', (int)$row['criado_por_id'] === $admin && $row['criado_em'] !== '' && $row['motivo_alteracao'] === 'Configuração exclusivamente sintética', 'Autoria, horário e motivo de cada versão');
    }
    $check('RF037', count($history[2]['faixas']) === 3 && $history[2]['faixas'][1]['peso_medio_min'] === '2.500', 'Faixas históricas consultáveis');
    $check('RF038', $snapshot() === $before, 'Comparar, revisar e consultar histórico não alteram estoque, parâmetros, produção, cálculos, efetivos ou auditoria');
    $reject('RF037',fn()=>$parameters->history($supervisor,$main),DomainException::class);
    $saveEffective($extra,'2.00',$lot);
    $negative = $consumption->compare($admin,array_replace($filter,['insumo_id'=>(string)$extra]));
    $check('RF036', $negative['estimated'] === '3.0300' && $negative['effective'] === '2.0000' && $negative['delta'] === '-1.0300' && $negative['percent'] === '-34.0' && $negative['highlight'], 'Desvio negativo mantém sinal e destaque usa módulo');

    // Borda complementar ausente nas suítes antigas: CE=0 COM efetivo não nulo.
    $p->prepare('INSERT INTO insumo(codigo,nome,categoria_id,unidade_medida_id,ativo,criado_em) VALUES(?,?,?,?,1,UTC_TIMESTAMP())')
        ->execute(['M5-ZERO-SINTETICO','Material sintético de resultado zero',$category,$unit]);
    $zeroItem = (int)$p->lastInsertId();
    $parameter($zeroItem,['modelo'=>'D','base_quantidade_fixa'=>'LOTE','fator'=>'0']);
    $zeroProduction = $production->save($admin,$productionInput(['identificacao'=>'M5-ZERO-SINTETICO','quantidade_aves'=>'1','peso_medio'=>'1','peso_total'=>'1']),$key);
    $f = $production->detail($manager,$zeroProduction,$key);
    $production->confirm($manager,$zeroProduction,['_versao'=>$f['version'],'confirmar'=>'1'],$key);
    $zeroLot = (int)$production->detail($admin,$zeroProduction,$key)['production']['lote_producao_id'];
    $saveEffective($zeroItem,'2.00',$zeroLot);
    $zeroFilter = array_replace($filter,['insumo_id'=>(string)$zeroItem,'lote_producao_id'=>(string)$zeroLot]);
    $before = $snapshot();
    $zero = $consumption->compare($auditor,$zeroFilter);
    $check('RF036', $zero['estimated'] === '0.0000' && $zero['effective'] === '2.0000' && $zero['delta'] === '2.0000' && $zero['percent'] === null, 'CE0 mantém absoluto e percentual não aplicável');
    $check('RF038', $consumption->review($admin,$zeroFilter)['implicitFactor'] === null, 'Modelo D não recebe divisor de aves/peso presumido');
    $check('RF038', $snapshot() === $before, 'Bordas de consulta não alteram dados');
    $check('RF034', (int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE insumo_id=' . $zeroItem)->fetchColumn() === 0, 'Resultado zero rastreável sem movimento de quantidade zero');
    echo 'Contagem por grupo: ' . json_encode($checks,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    echo 'M5 consolidado: ' . array_sum($checks) . " verificações aprovadas; 0 reprovadas.\n";
} catch (Throwable $e) {
    $failed = 1;
    fwrite(STDERR, 'M5 consolidado REPROVADO: ' . ($e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : get_class($e)) . "\n");
} finally {
    if ($p instanceof PDO && $p->inTransaction()) { $p->rollBack(); }
    $p = null;
}
exit($failed);
