<?php
declare(strict_types=1);
require __DIR__.'/../support/memoria_m5.php';
use Cogran\Services\{ProducaoService,ParametroConsumoService,ConflitoEdicaoException};
use Cogran\Repositories\ConsumoRepository;

$checks=0;
$check=static function(bool $ok,string $why)use(&$checks):void{if(!$ok)throw new RuntimeException($why);$checks++;};
$reject=static function(callable $f,string $class,string $why)use($check):void{
    try{$f();}catch(Throwable $e){$check($e instanceof $class,$why.': classe inesperada '.get_class($e));return;}
    throw new RuntimeException($why);
};
$setup=static function():array{
    [$p,,$policy]=memoriaM5();
    $p->prepare("INSERT INTO usuario(nome,login,senha_hash,cargo_id,ativo,troca_senha_obrigatoria,criado_em) VALUES(?,?,?,1,1,0,'2026-01-01')")
        ->execute(['Administrador sintético RF032','admin-rf032-sintetico',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT)]);
    return [$p,$policy,(int)$p->lastInsertId(),bin2hex(random_bytes(24))];
};
$snapshot=static function(PDO $p):array{
    $out=[];foreach(['registro_producao','calculo_consumo','movimentacao','auditoria'] as $t)$out[$t]=$p->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out;
};

// Caso observado na homologação: dois administradores e parâmetros ausentes.
[$p,$policy,$otherAdmin,$key]=$setup();$s=new ProducaoService($p,$policy);
$id=$s->save(1,m5ProductionInput($s,1,$key),$key);
$first=$s->detail($otherAdmin,$id,$key);
$reject(fn()=>$s->confirm(1,$id,['_versao'=>$s->detail(1,$id,$key)['version'],'confirmar'=>'1'],$key),DomainException::class,'Autoaprovação bloqueada');
$check($first['canConfirm'],'Segundo administrador pode confirmar REGISTRADO');
$result=$s->confirm($otherAdmin,$id,['_versao'=>$first['version'],'confirmar'=>'1'],$key);
$check($result['pending'],'Decisão preservada sem parâmetros, sem baixa');
$fresh=$s->detail($otherAdmin,$id,$key);$before=$snapshot($p);
$reject(fn()=>$s->confirm($otherAdmin,$id,['_versao'=>$fresh['version'],'confirmar'=>'1'],$key),ConflitoEdicaoException::class,'Confirmação repetida com formulário atualizado deve ser recusada');
$check($snapshot($p)===$before,'Repetição não altera produção, cálculo, livro ou auditoria');
$reject(fn()=>$s->confirm($otherAdmin,$id,['_versao'=>$first['version'],'confirmar'=>'1'],$key),ConflitoEdicaoException::class,'Formulário aberto antes da confirmação deve ser recusado');
$check($snapshot($p)===$before,'Formulário antigo sem efeitos');
$check(!$fresh['canConfirm']&&$fresh['canReanalyze']&&$fresh['canAnnul'],'CONFIRMADO oferece somente reanálise pendente/anulação');
$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='PRODUCAO_CONFIRMADA'")->fetchColumn()===1,'Uma auditoria da decisão mesmo com pendência');
$check((int)$p->query('SELECT COUNT(*) FROM calculo_consumo')->fetchColumn()===0,'Sem cálculo fictício por parâmetro ausente');
$decision=$fresh['production'];
$reject(fn()=>$s->reanalyze($otherAdmin,$id,['_versao'=>$fresh['version'],'confirmar'=>'1'],$key),ConflitoEdicaoException::class,'Token de confirmação não serve para reanálise');
$reject(fn()=>$s->reanalyze(1,$id,['_versao'=>$s->detail(1,$id,$key)['reanalysisVersion'],'confirmar'=>'1'],$key),DomainException::class,'Registrador não executa reanálise');
$reject(fn()=>$s->confirm(m4User($p,5),$id,['_versao'=>$first['version'],'confirmar'=>'1'],$key),DomainException::class,'Usuário sem permissão não confirma');
$fresh=$s->detail($otherAdmin,$id,$key);
$again=$s->reanalyze($otherAdmin,$id,['_versao'=>$fresh['reanalysisVersion'],'confirmar'=>'1'],$key);
$after=$s->detail($otherAdmin,$id,$key)['production'];
$check($again['pending'],'Reanálise explicitamente solicitada mantém ausência de parâmetros');
$check($after['confirmado_por_id']===$decision['confirmado_por_id']&&$after['confirmado_em']===$decision['confirmado_em'],'Reanálise preserva decisão original');
$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='PRODUCAO_CONFIRMADA'")->fetchColumn()===1,'Reanálise não duplica confirmação');
$check((int)$p->query("SELECT COUNT(*) FROM auditoria WHERE acao='CONSUMO_REANALISADO'")->fetchColumn()===1,'Reanálise tem evento próprio');
$check((new ConsumoRepository($p))->markProductionConfirmed($id,1,gmdate('Y-m-d H:i:s'),'[]')===0,'UPDATE condicional não reconfirma');

// Confirmação completa, acesso direto atualizado, correção e anulação.
[$p,$policy,$otherAdmin,$key]=$setup();$s=new ProducaoService($p,$policy);$ps=new ParametroConsumoService($p,$policy);
$ps->save(1,1,m5ParameterInput($ps,1,1,$key),$key);
$id=$s->save(1,m5ProductionInput($s,1,$key),$key);$f=$s->detail($otherAdmin,$id,$key);
$reject(fn()=>$s->reanalyze($otherAdmin,$id,['_versao'=>$f['reanalysisVersion'],'confirmar'=>'1'],$key),ConflitoEdicaoException::class,'REGISTRADO não aceita reanálise');
$check(!$s->confirm($otherAdmin,$id,['_versao'=>$f['version'],'confirmar'=>'1'],$key)['pending'],'Segundo administrador confirma integralmente');
$f=$s->detail($otherAdmin,$id,$key);$before=$snapshot($p);
$reject(fn()=>$s->confirm($otherAdmin,$id,['_versao'=>$f['version'],'confirmar'=>'1'],$key),ConflitoEdicaoException::class,'Backend direto recusa confirmação concluída');
$reject(fn()=>$s->reanalyze($otherAdmin,$id,['_versao'=>$f['reanalysisVersion'],'confirmar'=>'1'],$key),ConflitoEdicaoException::class,'Sem pendência não há reanálise');
$check($snapshot($p)===$before,'Nenhum efeito de repetição após consumo');
$check(!$f['canConfirm']&&!$f['canReanalyze']&&$f['canAnnul'],'Ações compatíveis com estado confirmado completo');
$check((int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE calculo_consumo_id IS NOT NULL')->fetchColumn()===1,'Uma baixa vinculada');
$form=$s->detail(1,$id,$key);$input=m5ProductionInput($s,1,$key,['quantidade_aves'=>'20','peso_total'=>'30.000','motivo_correcao'=>'Correção sintética RF032']);$input['_versao']=$form['correctionVersion'];
$next=$s->save(1,$input,$key,$id);$f=$s->detail($otherAdmin,$next,$key);$s->confirm($otherAdmin,$next,['_versao'=>$f['version'],'confirmar'=>'1'],$key);
$check($s->detail($otherAdmin,$id,$key)['production']['situacao']==='SUBSTITUIDO','Correção legítima substitui original com histórico');
$check((int)$p->query('SELECT COUNT(*) FROM movimentacao WHERE eh_estorno=1')->fetchColumn()===1,'Correção mantém compensação');
$f=$s->detail($otherAdmin,$next,$key);$s->annul($otherAdmin,$next,['_versao'=>$f['version'],'confirmar'=>'1','motivo'=>'Anulação sintética RF032'],$key);
$check($s->detail($otherAdmin,$next,$key)['production']['situacao']==='ANULADO','Anulação legítima preservada');
$check($p->query('SELECT saldo_posterior FROM movimentacao ORDER BY id DESC LIMIT 1')->fetchColumn()==='12.5000','Compensações restauram saldo sem apagar livro');
echo "RF032 confirmação única: $checks verificações aprovadas em SQLite isolado.\n";
