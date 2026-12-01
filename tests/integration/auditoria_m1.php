<?php
declare(strict_types=1);
require dirname(__DIR__).'/support/memoria_m1.php';
require dirname(__DIR__,2).'/scripts/diagnosticar_auditoria.php';
use Cogran\Services\{AutenticacaoService,UsuarioService};

/** Observa a conexão e as transações sem alterar os serviços de produção. */
class AuditoriaM1PDO extends MemoriaM1PDO
{
    public int $transactionNumber = 0;
    public array $writes = [];
    public array $commits = [];
    public function beginTransaction(): bool
    {
        $ok = parent::beginTransaction();
        if ($ok) $this->transactionNumber++;
        return $ok;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (preg_match('/\A(?:UPDATE [a-z_]+|INSERT INTO [a-z_]+)/', $query, $m)) {
            $this->writes[] = ['sql'=>$m[0], 'tx'=>$this->transactionNumber, 'atomic'=>$this->inTransaction()];
        }
        return parent::prepare($query, $options);
    }
    public function commit(): bool
    {
        $last = $this->query('SELECT acao FROM auditoria ORDER BY id DESC LIMIT 1')->fetchColumn();
        $ok = parent::commit();
        if ($ok) $this->commits[] = ['tx'=>$this->transactionNumber, 'last_action'=>$last];
        return $ok;
    }
}

$pdo = new AuditoriaM1PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
[$pdo,$password,$policy] = memoriaM1($pdo);
$localDay = (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$loginUtc = $localDay.' 12:00:00';
$now = (new DateTimeImmutable($loginUtc, new DateTimeZone('UTC')))->getTimestamp();
$auth = new AutenticacaoService($pdo,$policy,static function () use (&$now): int {return $now;});
$users = new UsuarioService($pdo,$policy);$key='chave-local-de-teste';$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
$fail=static function(callable $operation)use($check):void{try{$operation();throw new RuntimeException('Falha obrigatória não ocorreu');}catch(PDOException $e){$check(true,'Falha obrigatória propagada');}};
$snapshot=static function()use($pdo):array{$s=[];foreach(['usuario','sessao','senha_historico','auditoria'] as $t)$s[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $s;};
$last=static fn():array=>$pdo->query('SELECT * FROM auditoria ORDER BY id DESC LIMIT 1')->fetch();
$committed=static function(string $action,array $expected)use($pdo,$check):void{
    $lastCommit=end($pdo->commits);$writes=array_values(array_filter($pdo->writes,static fn($w)=>$w['tx']===$lastCommit['tx']));
    $check($lastCommit['last_action']===$action,'Auditoria presente no commit da operação');
    $check(count(array_filter($writes,static fn($w)=>!$w['atomic']))===0,'Escritas dentro da transação');
    foreach($expected as $sql)$check(in_array($sql,array_column($writes,'sql'),true),'Estado/sessões/auditoria na mesma transação e PDO');
};

$pdo->exec('UPDATE usuario SET tentativas_falhas=2 WHERE id=1');
$before=$snapshot();$pdo->falharSql='INSERT INTO auditoria';$fail(static fn()=>$auth->login('admin-fixture',$password));$pdo->falharSql=null;
$check($snapshot()===$before&&!$pdo->inTransaction(),'Login sem auditoria reverte contador e sessão');
$pdo->writes=[];$token=$auth->login('admin-fixture',$password);$a=$last();
$check($a['acao']==='LOGIN_SUCESSO'&&(int)$a['usuario_id']===1&&$a['resultado']==='SUCESSO','Login identifica conta autenticada');
$check($a['entidade']==='autenticacao'&&$a['entidade_id']===null,'Autenticação não é alteração administrativa de alvo');
$check($a['data_hora_utc']===$loginUtc,'Data de autenticação UTC');
$committed('LOGIN_SUCESSO',['UPDATE usuario','INSERT INTO sessao','INSERT INTO auditoria']);
$before=$snapshot();$pdo->falharSql='INSERT INTO auditoria';$fail(static fn()=>$auth->logout($token));$pdo->falharSql=null;
$check($snapshot()===$before&&!$pdo->inTransaction(),'Logout sem auditoria não encerra sessão parcialmente');
$auth->logout($token);$a=$last();$check($a['acao']==='LOGOUT'&&(int)$a['usuario_id']===1,'Logout voluntário auditado');
$committed('LOGOUT',['UPDATE sessao','INSERT INTO auditoria']);
$check($pdo->query('SELECT motivo_encerramento FROM sessao ORDER BY id DESC LIMIT 1')->fetchColumn()==='LOGOUT','Sessão confirma motivo voluntário');
$auth->login('conta-inexistente-fixture',$password);$a=$last();$check($a['acao']==='LOGIN_NEGADO'&&$a['usuario_id']===null,'Conta desconhecida mantém evento sem usuário associado');
$auth->denied(1,'gerenciar_usuarios');$check($last()['acao']==='ACESSO_NEGADO'&&$last()['entidade']==='gerenciar_usuarios','Negativa de autorização identificada');

$pdo->prepare('INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,2,1,0,?)')->execute(['Alvo ficticio','alvo-auditoria',password_hash($password,PASSWORD_DEFAULT),'2026-11-17 12:00:00']);$id=(int)$pdo->lastInsertId();
$targetToken=$auth->login('alvo-auditoria',$password);
$payload=static function(array $changes=[])use($users,$key,$id):array{$f=$users->stateForm(1,$id,$key);return array_replace(['_versao'=>$f['version'],'acao'=>$f['target']['ativo']?'desativar':'reativar','confirmar'=>'1','motivo'=>$f['target']['ativo']?'Motivo ficticio':''],$changes);};
$input=$payload();$before=$snapshot();$pdo->falharSql='INSERT INTO auditoria';$fail(static fn()=>$users->changeState(1,$id,$input,$key));$pdo->falharSql=null;
$check($snapshot()===$before&&!$pdo->inTransaction(),'Desativação sem auditoria reverte estado/motivo/sessões');
$users->changeState(1,$id,$payload(),$key);$a=$last();
$check($a['acao']==='USUARIO_DESATIVADO'&&(int)$a['usuario_id']===1&&(int)$a['entidade_id']===$id&&$a['entidade']==='usuario','Operador e alvo são distintos');
$check(json_decode($a['valores_anteriores'],true)['ativo']===1&&json_decode($a['valores_posteriores'],true)===['ativo'=>0,'motivo_desativacao'=>'Motivo ficticio'],'Auditoria antes/depois da desativação');
$committed('USUARIO_DESATIVADO',['UPDATE usuario','UPDATE sessao','INSERT INTO auditoria']);
$check($pdo->query('SELECT motivo_encerramento FROM sessao WHERE usuario_id='.$id)->fetchColumn()==='CONTA_DESATIVADA','Revogação não é logout');
$check((int)$pdo->query("SELECT COUNT(*) FROM auditoria WHERE usuario_id=$id AND acao='LOGOUT'")->fetchColumn()===0,'Revogação não fabrica logout voluntário');
$check($auth->login('alvo-auditoria',$password)===null&&$last()['acao']==='LOGIN_NEGADO','Login inativo negado e auditado');
$check($auth->status($targetToken)===null,'Sessão revogada continua recusada');
$input=$payload();$before=$snapshot();$pdo->falharSql='INSERT INTO auditoria';$fail(static fn()=>$users->changeState(1,$id,$input,$key));$pdo->falharSql=null;
$check($snapshot()===$before&&!$pdo->inTransaction(),'Reativação sem auditoria reverte estado/motivo');
$sessions=$pdo->query('SELECT * FROM sessao ORDER BY id')->fetchAll();$users->changeState(1,$id,$payload(),$key);$a=$last();
$check($a['acao']==='USUARIO_REATIVADO'&&(int)$a['usuario_id']===1&&(int)$a['entidade_id']===$id,'Reativação auditada com operador/alvo');
$check(json_decode($a['valores_posteriores'],true)===['ativo'=>1,'motivo_desativacao'=>'Motivo ficticio'],'Motivo autorizado preservado na reativação');
$committed('USUARIO_REATIVADO',['UPDATE usuario','INSERT INTO auditoria']);
$check($sessions===$pdo->query('SELECT * FROM sessao ORDER BY id')->fetchAll(),'Reativação não cria/reabre sessões');

// Fronteiras derivadas do dia local, inclusive em execuções após a data desta tarefa.
$repo=new Cogran\Repositories\AuditoriaRepository($pdo);
$options=['inicio'=>$localDay,'fim'=>$localDay];[$begin,$end]=intervaloDiagnosticoAuditoria($options);
$repo->event(null,'MARCADOR_ANTES','NEGADO',(new DateTimeImmutable($begin,new DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s'));
$repo->event(null,'MARCADOR_INICIO','NEGADO',$begin);
$repo->event(null,'MARCADOR_FIM','NEGADO',(new DateTimeImmutable($end,new DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s'));
$repo->event(null,'MARCADOR_FORA','NEGADO',$end);
$before=$snapshot();$all=consultarDiagnosticoAuditoria($pdo,$options);
$check($snapshot()===$before,'Diagnóstico não altera histórico');
$actions=array_column($all['eventos'],'acao');$check(!in_array('MARCADOR_ANTES',$actions,true)&&in_array('MARCADOR_INICIO',$actions,true)&&in_array('MARCADOR_FIM',$actions,true)&&!in_array('MARCADOR_FORA',$actions,true),'Limites do dia local sem perder últimas horas');
$check(intervaloDiagnosticoAuditoria(['inicio'=>'2026-11-17','fim'=>'2026-11-17'])===['2026-11-17 03:00:00','2026-11-18 03:00:00'],'Conversão de período para UTC');
$check(consultarDiagnosticoAuditoria($pdo,$options+['acao'=>'LOGIN_SUCESSO'])['eventos'][0]['data_hora_brasilia']===$localDay.' 09:00:00','Horário local de apresentação');
$target=consultarDiagnosticoAuditoria($pdo,$options+['alvo'=>(string)$id]);$check($target['total']===2,'Alvo encontra alteração pelo operador e exclui autenticações');
$operator=consultarDiagnosticoAuditoria($pdo,$options+['operador'=>'1','acao'=>'USUARIO_DESATIVADO']);$check($operator['total']===1&&(int)$operator['eventos'][0]['entidade_id']===$id,'Filtro por operador não confunde alvo');
$check(consultarDiagnosticoAuditoria($pdo,$options+['operador'=>(string)$id,'acao'=>'USUARIO_DESATIVADO'])['total']===0,'Filtro errado por alvo como operador explica ausência sem perder registros');
$check(consultarDiagnosticoAuditoria($pdo,$options+['acao'=>'LOGIN'])['total']===0,'Código exato de evento');
$check(count(array_filter($all['eventos'],static fn($e)=>$e['usuario_id']===null))>0,'Consulta sem joins mantém eventos anônimos');
$serialized=json_encode($all,JSON_THROW_ON_ERROR);$check(strpos($serialized,$password)===false&&strpos($serialized,$token)===false&&strpos($serialized,'motivo_desativacao')===false&&strpos($serialized,'valores_anteriores')===false,'Diagnóstico minimiza conteúdo e segredos');
foreach([['inicio'=>'2026-02-30'],['inicio'=>'2026-11-18','fim'=>'2026-11-17'],['alvo'=>"1 OR 1=1"],['acao'=>"LOGIN_SUCESSO' OR '1'='1"],['operador'=>[]]] as $bad){try{consultarDiagnosticoAuditoria($pdo,array_replace($options,$bad));throw new RuntimeException('Filtro inválido aceito');}catch(InvalidArgumentException $e){$check(true,'Filtro inválido rejeitado');}}
for($i=0;$i<110;$i++)$repo->event(null,'MARCADOR_LIMITE','NEGADO',$loginUtc);
$limited=consultarDiagnosticoAuditoria($pdo,$options+['acao'=>'MARCADOR_LIMITE']);$check($limited['total']===110&&$limited['exibidos']===100,'Limite de saída informa contagem completa');
$ids=array_map('intval',array_column($limited['eventos'],'id'));$sorted=$ids;rsort($sorted);$check($ids===$sorted,'Ordenação determinística por data/id');
echo "Auditoria M1 isolada: $checks verificações aprovadas; sem MariaDB.\n";
