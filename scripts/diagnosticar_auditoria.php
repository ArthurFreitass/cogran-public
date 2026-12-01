<?php
declare(strict_types=1);

// Diagnóstico local, não é endpoint RF049. Nunca executa escrita SQL.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Acesso negado');
}

/** Datas de calendário de Brasília, com fim inclusivo convertido em limite UTC exclusivo. */
function intervaloDiagnosticoAuditoria(array $options): array
{
    if (array_diff(array_keys($options), ['inicio','fim','operador','alvo','acao'])) {
        throw new InvalidArgumentException('Opção desconhecida.');
    }
    $zone = new DateTimeZone('America/Sao_Paulo');
    $today = (new DateTimeImmutable('now', $zone))->format('Y-m-d');
    $parse = static function ($value) use ($zone): DateTimeImmutable {
        if (!is_string($value)) throw new InvalidArgumentException('Data inválida.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
        if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Data inválida.');
        return $date;
    };
    $start = $parse($options['inicio'] ?? $today);
    $end = $parse($options['fim'] ?? $start->format('Y-m-d'));
    if ($end < $start) throw new InvalidArgumentException('Intervalo invertido.');
    return [$start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        $end->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')];
}

/** Projeção mínima, sem joins, payloads, contatos, origem ou identificadores secretos. */
function consultarDiagnosticoAuditoria(PDO $pdo, array $options): array
{
    [$start, $end] = intervaloDiagnosticoAuditoria($options);
    $where = ['data_hora_utc>=?', 'data_hora_utc<?'];
    $args = [$start, $end];
    foreach (['operador','alvo'] as $key) {
        if (!array_key_exists($key, $options)) continue;
        $value = $options[$key];
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $value) || (float)$value > 4294967295) {
            throw new InvalidArgumentException('Identificador inválido.');
        }
        if ($key === 'operador') { $where[] = 'usuario_id=?'; $args[] = $value; }
        else { $where[] = "entidade='usuario' AND entidade_id=?"; $args[] = $value; }
    }
    if (array_key_exists('acao', $options)) {
        if (!is_string($options['acao']) || !preg_match('/\A[A-Z][A-Z0-9_]{0,59}\z/', $options['acao'])) {
            throw new InvalidArgumentException('Código de ação inválido.');
        }
        $where[] = 'acao=?'; $args[] = $options['acao'];
    }
    $clause = ' WHERE '.implode(' AND ', $where);
    $s = $pdo->prepare('SELECT COUNT(*) FROM auditoria'.$clause);
    $s->execute($args); $total = (int)$s->fetchColumn();
    $s = $pdo->prepare('SELECT acao,resultado,COUNT(*) AS total FROM auditoria'.$clause.' GROUP BY acao,resultado ORDER BY acao,resultado');
    $s->execute($args); $groups = $s->fetchAll(PDO::FETCH_ASSOC);
    $s = $pdo->prepare('SELECT id,data_hora_utc,usuario_id,acao,entidade,entidade_id,resultado FROM auditoria'.$clause.' ORDER BY data_hora_utc DESC,id DESC LIMIT 100');
    $s->execute($args); $events = $s->fetchAll(PDO::FETCH_ASSOC);
    foreach ($events as &$event) {
        $event['data_hora_brasilia'] = (new DateTimeImmutable($event['data_hora_utc'], new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s');
    }
    unset($event);
    return ['inicio_utc'=>$start,'fim_utc_exclusivo'=>$end,'total'=>$total,
        'exibidos'=>count($events),'limite'=>100,'totais_por_acao'=>$groups,'eventos'=>$events];
}

// Permite testar as mesmas consultas com PDO SQLite injetado sem abrir configuração real.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;
ini_set('display_errors', '0');
ini_set('log_errors', '0');
try {
    $options = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!preg_match('/\A--(inicio|fim|operador|alvo|acao)=(.+)\z/', $arg, $match) || isset($options[$match[1]])) {
            throw new InvalidArgumentException('Argumento inválido ou repetido.');
        }
        $options[$match[1]] = $match[2];
    }
    intervaloDiagnosticoAuditoria($options);
    $cfg = require dirname(__DIR__).'/config/database.php';
    if (!is_array($cfg)) throw new RuntimeException('Configuração inválida.');
    foreach (['host','port','name','username','password'] as $key) {
        if (!isset($cfg[$key]) || !is_string($cfg[$key])) throw new RuntimeException('Configuração inválida.');
    }
    if ($cfg['name'] !== 'cogran' || $cfg['host'] === '' || preg_match('/[;\x00-\x20]/', $cfg['host'])
        || !ctype_digit($cfg['port']) || (int)$cfg['port'] < 1 || (int)$cfg['port'] > 65535) throw new RuntimeException('Configuração inválida.');
    // Database::connect() aplica SET time_zone. Aqui a exigência é somente SELECT.
    $pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['name']),
        $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    unset($cfg);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'cogran') throw new RuntimeException('Banco incorreto.');
    echo json_encode(consultarDiagnosticoAuditoria($pdo, $options), JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "Diagnóstico indisponível: confira as opções, a conexão local e a tabela auditoria. Nenhuma escrita foi executada.\n");
    exit(1);
}
