<?php
declare(strict_types=1);

/** Diagnósticos de manutenção deliberadamente sem mensagens brutas do driver. */
final class BootstrapAdminException extends RuntimeException {}

final class BootstrapAdmin
{
    public static function fail(string $code,string $message): void
    { throw new BootstrapAdminException($code.': '.$message.' Nenhuma conta foi criada.'); }

    public static function databaseError(PDOException $e): BootstrapAdminException
    {
        $driver=(int)($e->errorInfo[1]??$e->getCode());
        $messages=[
            1045=>['ACESSO_BANCO_NEGADO','Confira localmente as credenciais e a autorização de conexão em config/database.php.'],
            1044=>['PERMISSAO_BANCO','A conta de conexão não tem acesso ao banco selecionado.'],
            1049=>['BANCO_INEXISTENTE','O banco configurado não existe. Confira o nome criado pelo instalador.'],
            2002=>['BANCO_INDISPONIVEL','Confira se MariaDB está iniciado e se host e porta estão corretos.'],
            2003=>['BANCO_INDISPONIVEL','Confira se MariaDB está iniciado e se host e porta estão corretos.'],
            2006=>['BANCO_INDISPONIVEL','A conexão foi interrompida. Confira MariaDB antes de tentar novamente.'],
            2013=>['BANCO_INDISPONIVEL','A conexão foi interrompida. Confira MariaDB antes de tentar novamente.'],
            1142=>['PERMISSAO_ESCRITA','A conta de banco não possui a permissão necessária. Revise os acessos ao banco desta instalação.'],
            1143=>['PERMISSAO_ESCRITA','A conta de banco não possui a permissão necessária. Revise os acessos ao banco desta instalação.'],
            1227=>['PERMISSAO_ESCRITA','A conta de banco não possui a permissão necessária. Revise os acessos ao banco desta instalação.'],
            1062=>['USUARIO_EXISTENTE','Há conflito de unicidade. O bootstrap só permite o primeiro usuário.'],
            1146=>['ESTRUTURA_INCOMPATIVEL','Uma tabela necessária está ausente. Confira a instalação do schema consolidado.'],
            1054=>['ESTRUTURA_INCOMPATIVEL','Uma coluna necessária está ausente. Confira a instalação do schema consolidado.'],
        ];
        if(in_array($driver,[1048,1451,1452,3819,4025],true))$m=['ERRO_INTEGRIDADE','Uma restrição de integridade recusou a operação. Revise a instalação antes de nova tentativa.'];
        else $m=$messages[$driver]??['FALHA_TRANSACIONAL','A operação foi interrompida. Confira a integridade da instalação antes de tentar novamente.'];
        return new BootstrapAdminException($m[0].': '.$m[1].' Nenhuma conta foi criada.');
    }

    /** SELECTs apenas; nunca lê configurações de outra cópia ou escolhe banco padrão. */
    public static function connect(string $root,?string $expected=null): array
    {
        if(!extension_loaded('pdo_mysql'))self::fail('DEPENDENCIA_PHP','Habilite pdo_mysql no PHP utilizado pelo assistente.');
        $file=$root.'/config/database.php';
        if(!is_file($file))self::fail('CONFIGURACAO_AUSENTE','Crie config/database.php nesta cópia a partir de database.example.php e configure o banco novo.');
        ob_start();
        try{$c=require $file;}catch(Throwable $e){self::fail('CONFIGURACAO_INVALIDA','Revise a sintaxe de config/database.php nesta cópia.');}
        finally{ob_end_clean();}
        if(!is_array($c))self::fail('CONFIGURACAO_INVALIDA','config/database.php deve retornar um array.');
        foreach(['host','port','name','username','password'] as $key)
            if(!isset($c[$key])||!is_string($c[$key]))self::fail('CONFIGURACAO_INVALIDA','Confira os campos host, port, name, username e password; os valores devem ser strings.');
        if($c['host']===''||$c['name']===''||$c['username']===''||preg_match('/[;\x00-\x20]/',$c['host'].$c['name'])
            ||!ctype_digit($c['port'])||(int)$c['port']<1||(int)$c['port']>65535||$c['password']==='CONFIGURE_LOCALMENTE')
            self::fail('CONFIGURACAO_INVALIDA','Confira os valores locais de conexão e substitua os marcadores do exemplo.');
        if($expected!==null&&($expected===''||$expected!==$c['name']))self::fail('BANCO_INCORRETO','O banco confirmado difere de config/database.php. Confira o nome usado no instalador.');
        try{
            $p=new PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['name'].';charset=utf8mb4',$c['username'],$c['password'],
                [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3]);
            $r=$p->query('SELECT DATABASE() banco,@@port porta,VERSION() versao')->fetch();
            if($r['banco']!==$c['name']||(int)$r['porta']!==(int)$c['port'])self::fail('BANCO_INCORRETO','A identidade retornada pelo servidor difere da configuração.');
            if(!str_starts_with($r['versao'],'10.4.32-MariaDB'))self::fail('SERVIDOR_INCOMPATIVEL','Este instalador foi validado com MariaDB 10.4.32.');
            // LIMIT 0 confere o contrato sem selecionar hashes nem exigir privilégio TRIGGER.
            $p->query('SELECT id,nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,tentativas_falhas,criado_em FROM usuario LIMIT 0')->closeCursor();
            $p->query('SELECT id,nome,ativo FROM cargo LIMIT 0')->closeCursor();
            $p->query('SELECT usuario_id,senha_hash,criado_em FROM senha_historico LIMIT 0')->closeCursor();
            $p->query('SELECT data_hora_utc,usuario_id,acao,entidade,resultado,origem FROM auditoria LIMIT 0')->closeCursor();
            return [$p,['banco'=>$r['banco'],'host'=>$c['host'],'porta'=>(int)$r['porta'],'versao'=>$r['versao'],'php'=>PHP_VERSION,
                'configuracao'=>'config/database.php desta cópia','usuarios'=>(int)$p->query('SELECT COUNT(*) FROM usuario')->fetchColumn()]];
        }catch(PDOException $e){throw self::databaseError($e);}
    }

    public static function create(string $root,array $data): void
    {
        foreach(['nome','login','senha','confirmacao','banco_esperado'] as $key)
            if(!isset($data[$key])||!is_string($data[$key]))self::fail('DADOS_INVALIDOS','O campo '.$key.' deve ser informado como texto pelo assistente PowerShell.');
        $name=trim($data['nome']);$login=trim($data['login']);
        if($name===''||mb_strlen($name)>120||$login===''||mb_strlen($login)>60||preg_match('/[\x00-\x1f]/',$name.$login))self::fail('DADOS_INVALIDOS','Revise nome e usuário: obrigatórios, sem controles, até 120 e 60 caracteres.');
        if(!hash_equals($data['senha'],$data['confirmacao']))self::fail('CONFIRMACAO_DIFERENTE','A confirmação da senha não coincide.');
        $policy=require $root.'/config/auth.php';
        $errors=\Cogran\Services\PoliticaSenha::errors($data['senha'],$policy);
        if($errors)self::fail('SENHA_REJEITADA',implode(' ',$errors));
        [$p]=self::connect($root,$data['banco_esperado']);
        try{
            $p->beginTransaction();
            $role=$p->query("SELECT id FROM cargo WHERE nome='Administrador' AND ativo=1 FOR UPDATE")->fetchColumn();
            if(!$role)self::fail('CARGO_AUSENTE','O cargo técnico Administrador ativo está ausente. Confira os seeds; não os reaplique sobre dados existentes.');
            if((int)$p->query('SELECT COUNT(*) FROM usuario')->fetchColumn()!==0)self::fail('USUARIOS_EXISTENTES','Este banco já possui usuários. Use o acesso existente ou o procedimento autorizado de recuperação.');
            $hash=password_hash($data['senha'],PASSWORD_DEFAULT);unset($data);
            $now=gmdate('Y-m-d H:i:s');
            $p->prepare('INSERT INTO usuario (nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,tentativas_falhas,criado_em) VALUES (?,?,?,?,1,1,0,?)')->execute([$name,$login,$hash,(int)$role,$now]);
            $id=(int)$p->lastInsertId();
            (new \Cogran\Repositories\UsuarioRepository($p))->rememberPassword($id,$hash,$now);
            (new \Cogran\Repositories\AuditoriaRepository($p))->event($id,'PRIMEIRO_ADMINISTRADOR','SUCESSO',$now);
            $p->commit();
        }catch(Throwable $e){
            if($p->inTransaction())$p->rollBack();
            if($e instanceof PDOException)throw self::databaseError($e);
            throw $e;
        }
    }
}
