<?php
declare(strict_types=1);
/** Incluído somente pela instalação MariaDB TEMP já identificada. */
function bootstrapAdminCases(PDO $p,string $root,string $rawRoot,string $work,array $db,array $admin,callable $check): void
{
    $file=$root.'/config/database.php';$original=file_get_contents($file);
    $write=static function(array $config)use($file):void{file_put_contents($file,"<?php\nreturn ".var_export($config,true).";\n");};
    $counts=static function()use($p):array{return array_map('intval',[$p->query('SELECT COUNT(*) FROM usuario')->fetchColumn(),$p->query('SELECT COUNT(*) FROM senha_historico')->fetchColumn(),$p->query('SELECT COUNT(*) FROM auditoria')->fetchColumn()]);};
    $run=static function(array $data,string $expected,string $label,bool $wrapper=false)use($root,$rawRoot,$work,$check,$counts):void{
        $before=$counts();
        $command=$wrapper?['powershell.exe','-NoProfile','-ExecutionPolicy','Bypass','-File',$root.'/tests/support/bootstrap-admin-wrapper.ps1','-Wrapper',$rawRoot.'/scripts/criar_admin.ps1','-PhpExecutable',PHP_BINARY]:[PHP_BINARY,$root.'/scripts/criar_admin.php','--entrada-segura'];
        [$code,$out,$err]=installProcess($command,$work,$data);
        $safeCode=preg_match('/[A-Z_]{3,}:/',$out.$err,$m)?$m[0]:'sem código'; $check($code!==0&&str_contains($out.$err,$expected),$label.' diagnosticado ('.$safeCode.': '.(preg_match('/DADOS_INVALIDOS:[^\\r\\n]*/',$out.$err,$detail)?$detail[0]:'').')');
        $check($counts()===$before,$label.' sem escrita parcial');
        $check(!str_contains($out.$err,$data['senha'])&&!str_contains($out.$err,'SQLSTATE')&&!str_contains($out.$err,'Stack trace'),$label.' sem exposição');
    };
    try{
        rename($file,$file.'.fixture');$run($admin,'CONFIGURACAO_AUSENTE','Configuração ausente pelo wrapper',true);rename($file.'.fixture',$file);
        file_put_contents($file,'<?php return [;');$run($admin,'CONFIGURACAO_INVALIDA','Configuração com erro PHP');
        $bad=$db;$bad['port']=(int)$bad['port'];$write($bad);$run($admin,'CONFIGURACAO_INVALIDA','Tipo da porta inválido');
        $bad=$db;$bad['name']='base_sintetica_inexistente';$write($bad);$run($admin,'BANCO_INEXISTENTE','Banco inexistente pelo wrapper',true);
        // Usar socket reservado e fechado antes da tentativa para recusar a conexão TCP.
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);$closedPort=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);
        $bad=$db;$bad['port']=(string)$closedPort;fclose($socket);$write($bad);$run($admin,'BANCO_INDISPONIVEL','Conexão indisponível');
        $write($db);$bad=$admin;$bad['banco_esperado']='outro_banco_sintetico';$run($bad,'BANCO_INCORRETO','Destino divergente pelo wrapper',true);$run($bad,'BANCO_INCORRETO','Destino divergente pelo PHP');
        $bad=$admin;$bad['senha']=$bad['confirmacao']=bin2hex(random_bytes(2));$run($bad,'SENHA_REJEITADA','Senha fora da política pelo wrapper',true);
        $bad=$admin;$bad['confirmacao']=bin2hex(random_bytes(20));$run($bad,'CONFIRMACAO_DIFERENTE','Confirmação divergente');
        $p->exec("UPDATE cargo SET ativo=0 WHERE nome='Administrador'");$run($admin,'CARGO_AUSENTE','Cargo técnico ausente');$p->exec("UPDATE cargo SET ativo=1 WHERE nome='Administrador'");
        // Conta exclusiva desta instância descartável, sem concessões no ambiente real.
        $readUser='bootstrap_leitura';$secret=bin2hex(random_bytes(20));
        $p->exec("CREATE USER 'bootstrap_leitura'@'127.0.0.1' IDENTIFIED BY ".$p->quote($secret));
        $p->exec('GRANT SELECT ON `cogran_public_teste`.* TO \'bootstrap_leitura\'@\'127.0.0.1\'');
        $bad=$db;$bad['username']=$readUser;$bad['password']=$secret;$write($bad);$run($admin,'PERMISSAO_ESCRITA','Conta sem INSERT');
        $bad['password']=bin2hex(random_bytes(20));$write($bad);$run($admin,'ACESSO_BANCO_NEGADO','Credencial de conexão inválida');
        $write($db);
        // Falha tardia após inserir usuário e histórico: rollback deve desfazer os dois.
        $p->exec("CREATE TRIGGER bootstrap_falha BEFORE INSERT ON auditoria FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Falha sintetica de auditoria'");
        $run($admin,'FALHA_TRANSACIONAL','Falha tardia e rollback');$p->exec('DROP TRIGGER bootstrap_falha');
        $p->exec("CREATE TRIGGER bootstrap_integridade BEFORE INSERT ON usuario FOR EACH ROW SET NEW.cargo_id=4294967295");
        $run($admin,'ERRO_INTEGRIDADE','Violação referencial');$p->exec('DROP TRIGGER bootstrap_integridade');
        // A conta normal não precisa de privilégios DDL/TRIGGER para o bootstrap.
        $p->exec('GRANT INSERT,UPDATE,DELETE ON `cogran_public_teste`.* TO \'bootstrap_leitura\'@\'127.0.0.1\'');
        $bad=$db;$bad['username']=$readUser;$bad['password']=$secret;$write($bad);
    }finally{
        // O chamador utiliza a conta de aplicação sintética no cenário positivo.
        if(!isset($secret))file_put_contents($file,$original);
    }
}
