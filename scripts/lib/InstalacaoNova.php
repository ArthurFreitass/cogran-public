<?php
declare(strict_types=1);

/** Instalação local em um banco INEXISTENTE. Não é atualizador de bancos em uso. */
final class InstalacaoNova
{
    public const SQL_FILES = ['database/schema.sql', 'database/seeds.sql'];
    public const TABLES = [
        'cargo','permissao','cargo_permissao','usuario','senha_historico','sessao',
        'categoria','unidade_medida','insumo','insumo_custo','insumo_parametro_reposicao',
        'tipo_movimentacao','motivo_movimentacao','importacao','importacao_erro',
        'inventario','inventario_responsavel','inventario_item','contagem_fisica',
        'causa_divergencia','divergencia','solicitacao_ajuste','lote_producao',
        'registro_producao','modelo_consumo','parametro_consumo','parametro_consumo_faixa',
        'calculo_consumo','consumo_efetivo','movimentacao','alerta','parametro_global','auditoria',
    ];
    public static function requirements(): void
    {
        if (PHP_VERSION_ID < 80000) throw new RuntimeException('PHP 8.0 ou superior necessário; somente 8.0.30 foi validado.');
        foreach (['pdo_mysql','mbstring','bcmath','fileinfo','iconv','json','session','openssl','zip','SimpleXML','dom','xmlreader','xmlwriter','zlib'] as $extension) {
            if (!extension_loaded($extension)) throw new RuntimeException('Extensão PHP ausente: '.$extension);
        }
    }
    public static function statements(string $sql): array
    {
        $delimiter = ';'; $buffer = ''; $out = [];
        foreach (preg_split('/\R/', $sql) as $line) {
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) {
                if (trim($buffer) !== '') throw new RuntimeException('DELIMITER em posição inválida.');
                $delimiter = $m[1]; continue;
            }
            if (trim($line) === '' || str_starts_with(ltrim($line), '--')) continue;
            $buffer .= $line."\n";
            if (str_ends_with(rtrim($buffer), $delimiter)) {
                $out[] = substr(rtrim($buffer), 0, -strlen($delimiter)); $buffer = '';
            }
        }
        if (trim($buffer) !== '') throw new RuntimeException('Script SQL incompleto.');
        return $out;
    }
    private static function validateStatement(string $statement, bool $seed): void
    {
        $allowed = $seed ? '/\AINSERT INTO\b/i' : '/\ACREATE (?:TABLE|TRIGGER)\b/i';
        if (!preg_match($allowed, $statement)
            || preg_match('/^\s*(?:USE|CREATE DATABASE|DROP DATABASE)\b/im', $statement)) {
            throw new RuntimeException('Instrução fora do schema/seed de instalação nova.');
        }
    }
    private static function execute(PDO $p, string $sql, bool $seed): void
    {
        foreach (self::statements($sql) as $statement) {
            self::validateStatement($statement, $seed);
            $p->exec($statement); // ERRMODE_EXCEPTION: interromper no primeiro erro.
        }
    }
    private static function diagnostics(PDO $p, string $file): int
    {
        $count = 0;
        foreach (self::statements(file_get_contents($file)) as $statement) {
            if (!preg_match('/\ASELECT\b/i', $statement)) throw new RuntimeException('Verificador não é exclusivamente SELECT.');
            $rows = $p->query($statement)->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) foreach ($row as $key => $value) {
                if (in_array($key, ['totais_inconsistentes','movimentos_sem_importacao','orfaos','fotografias_invalidas',
                    'referencias_incompativeis','configuracoes_sobrepostas','movimentos_saldo_invalido','custos_corte_incompativeis','contagens_referencia_incompativeis','calculos_com_movimento_duplicado','movimentos_calculados_incoerentes','confirmacoes_sem_segregacao'], true)
                    && (int)$value !== 0) throw new RuntimeException('Diagnóstico de integridade não zerado.');
                if ($key === 'duplicados') throw new RuntimeException('Diagnóstico encontrou duplicações.');
            }
            $count++;
        }
        return $count;
    }
    public static function install(array $c, string $root): array
    {
        self::requirements();
        foreach (['host','port','name','username','password','confirmar'] as $key) {
            if (!isset($c[$key]) || !is_string($c[$key])) throw new RuntimeException('Dados de instalação incompletos.');
        }
        if ($c['confirmar'] !== 'CRIAR BANCO NOVO' || $c['host'] !== '127.0.0.1'
            || !ctype_digit($c['port']) || (int)$c['port'] < 1 || (int)$c['port'] > 65535
            || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/', $c['name']) || $c['username'] === '') {
            throw new RuntimeException('Destino local ou confirmação inválidos.');
        }
        $p = new PDO('mysql:host=127.0.0.1;port='.$c['port'].';charset=utf8mb4', $c['username'], $c['password'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_TIMEOUT=>5]);
        $server = $p->query('SELECT VERSION() v,@@port p')->fetch();
        if (!str_starts_with($server['v'], '10.4.32-MariaDB') || (int)$server['p'] !== (int)$c['port']) {
            throw new RuntimeException('Instalador validado para MariaDB 10.4.32; servidor não confirmado.');
        }
        $q = $p->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
        $q->execute([$c['name']]);
        if ((int)$q->fetchColumn() !== 0) throw new RuntimeException('Banco já existe. Nada foi aplicado; não há modo de sobrescrita.');
        // Primeira distribuição: definições finais diretas, sem alterações incrementais.
        $schema = file_get_contents($root.'/database/schema.sql');
        $seed = preg_replace('/^USE cogran;\s*/m', '', file_get_contents($root.'/database/seeds.sql'), 1, $replaced);
        if ($replaced !== 1) throw new RuntimeException('Cabeçalho dos seeds mudou.');
        $steps = ['database/schema.sql'=>$schema, 'database/seeds.sql'=>$seed];
        foreach ($steps as $file=>$sql) {
            $statements = self::statements($sql);
            if ($statements === []) throw new RuntimeException('Script de instalação vazio.');
            foreach ($statements as $statement) self::validateStatement($statement, $file==='database/seeds.sql');
        }
        $stage = 'criação do banco'; $diagnostics = 0;
        try {
            // Sem IF NOT EXISTS: uma corrida não pode reutilizar banco criado por outra pessoa.
            $p->exec('CREATE DATABASE `'.$c['name'].'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $p->exec('USE `'.$c['name'].'`');
            $p->exec("SET time_zone = '+00:00'");
            foreach ($steps as $stage=>$sql) self::execute($p, $sql, $stage==='database/seeds.sql');
            foreach (['estrutura.sql','integridade.sql'] as $file) {
                $diagnostics += self::diagnostics($p, $root.'/database/verificacoes/'.$file);
            }
            $result = self::verify($p);
            return $result + ['banco'=>$c['name'], 'versao'=>$server['v'], 'arquivos_sql'=>self::SQL_FILES,
                'diagnosticos_select'=>$diagnostics, 'usuarios'=>0, 'dados_operacionais'=>0];
        } catch (Throwable $e) {
            // DDL faz commit implícito: preservar a evidência, nunca apagar/reaplicar.
            throw new RuntimeException('Instalação interrompida na etapa '.$stage.'. Pode haver DDL parcial. Não repetir nem restaurar automaticamente; analisar antes de nova escrita.');
        }
    }
    public static function verify(PDO $p): array
    {
        $checks = 0;
        $check = static function(bool $ok, string $why) use (&$checks): void { if (!$ok) throw new RuntimeException($why); $checks++; };
        $counts = [
            'tabelas'=>(int)$p->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\'')->fetchColumn(),
            'triggers'=>(int)$p->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')->fetchColumn(),
            'fks'=>(int)$p->query('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')->fetchColumn(),
            'indices'=>(int)$p->query('SELECT COUNT(*) FROM (SELECT TABLE_NAME,INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() GROUP BY TABLE_NAME,INDEX_NAME) i')->fetchColumn(),
        ];
        $check($counts === ['tabelas'=>33,'triggers'=>31,'fks'=>70,'indices'=>126], 'Estrutura final diferente da instalação validada.');
        $structural = ['cargo'=>5,'permissao'=>27,'cargo_permissao'=>78,'tipo_movimentacao'=>6,'modelo_consumo'=>4,'motivo_movimentacao'=>1];
        foreach (self::TABLES as $table) {
            $n = (int)$p->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
            $check($n === ($structural[$table] ?? 0), 'Contagem inesperada após instalação: '.$table);
        }
        $check((int)$p->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sessao' AND COLUMN_NAME='inatividade_segundos_inicio' AND IS_NULLABLE='YES'")->fetchColumn() === 1, 'Coluna M9 ausente.');
        $check((int)$p->query("SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='ck_m9_sessao_inatividade_inicio'")->fetchColumn() === 1, 'CHECK M9 ausente.');
        $fks = $p->query('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION')->fetchAll();
        $groups = [];
        foreach ($fks as $fk) $groups[$fk['TABLE_NAME'].':'.$fk['CONSTRAINT_NAME']][] = $fk;
        foreach ($groups as $columns) {
            $on = $required = [];
            foreach ($columns as $fk) {
                foreach (['TABLE_NAME','COLUMN_NAME','REFERENCED_TABLE_NAME','REFERENCED_COLUMN_NAME'] as $key)
                    if (!preg_match('/\A[a-z_]+\z/', $fk[$key])) throw new RuntimeException('Metadado inválido.');
                $on[] = 'a.`'.$fk['COLUMN_NAME'].'`=b.`'.$fk['REFERENCED_COLUMN_NAME'].'`';
                $required[] = 'a.`'.$fk['COLUMN_NAME'].'` IS NOT NULL';
            }
            $first = $columns[0];
            $sql = 'SELECT COUNT(*) FROM `'.$first['TABLE_NAME'].'` a LEFT JOIN `'.$first['REFERENCED_TABLE_NAME'].'` b ON '.implode(' AND ', $on).' WHERE '.implode(' AND ', $required).' AND b.`'.$first['REFERENCED_COLUMN_NAME'].'` IS NULL';
            $check((int)$p->query($sql)->fetchColumn()===0, 'Referência simples/composta órfã.');
        }
        $check((int)$p->query('SELECT @@foreign_key_checks')->fetchColumn()===1, 'FKs devem permanecer habilitadas.');
        $check((int)$p->query('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()===295, '295 colunas finais necessárias.');
        $check((int)$p->query('SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')->fetchColumn()===49, '49 CHECKs finais necessários.');
        return ['aprovadas'=>$checks,'reprovadas'=>0,'estrutura'=>$counts,'registros_estruturais'=>array_sum($structural)];
    }
}
