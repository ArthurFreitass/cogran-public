<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m3.php';
use Cogran\Services\{MovimentacaoService,DadosMovimentacao,SaldoEstoqueService,ConflitoEdicaoException,InsumoService};
ensaioM2Parte2('RF016 entrada',static function($check,$reject):void{
    [$p,,$policy]=memoriaM3();$clock=static fn():string=>'2026-11-18 20:00:30';$key='sessao-ficticia-rf016';
    $s=new MovimentacaoService($p,$policy,null,$clock);
    $form=static fn(int $id=1,int $actor=1):array=>$s->form($actor,$id,$key);
    $input=static fn(array $patch=[]):array=>array_replace(['_versao'=>$form()['version'],'insumo_id'=>'1','quantidade'=>'1','ocorrencia'=>'2026-11-18T17:00','documento'=>'NF-001','confirmar'=>'1'],$patch);
    $before=snapshotM2Parte2($p);$f=$form();
    $check($f['selected']['saldo']==='12.5000'&&$f['localNow']==='2026-11-18T17:00','Saldo do histórico e fuso do formulário');
    $v=$input(['quantidade'=>'10,50','documento'=>'  nf-   001  ','fornecedor'=>'Fornecedor <fictício>','custo_unitario'=>'9,50']);
    $id=$s->entry(1,$v,$key);$d=$s->detail(1,$id)['movement'];
    $check($d['quantidade']==='10.5000'&&$d['saldo_anterior']==='12.5000'&&$d['saldo_posterior']==='23.0000','Entrada decimal aumenta exatamente o saldo');
    $check($d['documento_referencia']==='NF- 001'&&$d['fornecedor']==='Fornecedor <fictício>'&&$d['custo_unitario']==='9.5000','Documento normalizado, fornecedor e custo informativo');
    $check($d['data_hora_ocorrencia']==='2026-11-18 20:00:00'&&$d['data_hora_registro']===$clock()&&(int)$d['usuario_id']===1,'Datas distintas e autor no servidor');
    $check($form()['selected']['saldo']==='23.0000','Saldo atual derivado consistente');
    $check(\Cogran\Services\DecimalEstoque::scaled((string)$s->detail(1,$id)['stock']['saldo'])===\Cogran\Services\DecimalEstoque::scaled($d['saldo_posterior']),'Saldo da confirmação igual à soma e ao snapshot do lançamento');
    $check($s->detail(1,$id)['stock']['situacao']['nivel']==='INDEFINIDO','Entrada sem consumo mantém a informação de base ausente');
    $check($p->query('SELECT * FROM insumo_custo ORDER BY id')->fetchAll()===$before['insumo_custo'],'Custo da entrada não altera custo cadastral');
    $audit=$p->query("SELECT * FROM auditoria WHERE acao='ENTRADA_REGISTRADA'")->fetch();
    $payload=json_decode($audit['valores_posteriores'],true);
    $check((int)$audit['usuario_id']===1&&(int)$audit['entidade_id']===$id&&$audit['resultado']==='SUCESSO'&&$payload['saldo_posterior']==='23.0000','Auditoria atômica e snapshot');
    $check(!isset($payload['_versao'])&&!isset($payload['_csrf']),'Auditoria sem assinatura/CSRF');
    $reject(static fn()=>$s->entry(1,$v,$key),ConflitoEdicaoException::class,'Reenvio/duplo clique não repete a entrada');
    $reject(static fn()=>$s->entry(1,$input(['documento'=>'nf- 001']),$key),InvalidArgumentException::class,'Documento repetido após nova confirmação');
    $check((int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===2,'Somente uma entrada efetiva além do saldo inicial');
    $s->entry(1,$input(['documento'=>'NF-002']),$key);$check($form()['selected']['saldo']==='24.0000','Quantidade inteira');
    foreach(['0','-1','1.001','texto','1e3','1.000,50','1,2.3','999999999999','+1',[],null] as $quantity){
        $snap=snapshotM2Parte2($p);$reject(static fn()=>$s->entry(1,$input(['documento'=>'INVALIDA','quantidade'=>$quantity]),$key),InvalidArgumentException::class,'Quantidade inválida');
        $check(snapshotM2Parte2($p)===$snap,'Quantidade inválida sem persistência');
    }
    foreach([['documento'=>''],['documento'=>str_repeat('A',61)],['fornecedor'=>str_repeat('X',121)],['custo_unitario'=>'-1'],['confirmar'=>'0'],['saldo'=>'100'],['unidade_medida_id'=>'2'],['situacao'=>'ESTORNADA']] as $patch){
        $snap=snapshotM2Parte2($p);$reject(static fn()=>$s->entry(1,$input($patch),$key),InvalidArgumentException::class,'Campo proibido/inválido');$check(snapshotM2Parte2($p)===$snap,'Sem alteração parcial');
    }
    $reject(static fn()=>$s->entry(1,$input(['insumo_id'=>'x']),$key),InvalidArgumentException::class,'ID manipulado');
    $reject(static fn()=>$s->form(1,999,$key),OutOfBoundsException::class,'Insumo inexistente');
    $p->exec('UPDATE insumo SET ativo=0 WHERE id=1');$reject(static fn()=>$form(),InvalidArgumentException::class,'Inativo não selecionável');$reject(static fn()=>$s->entry(1,$v,$key),InvalidArgumentException::class,'Inativo relido no POST');$p->exec('UPDATE insumo SET ativo=1 WHERE id=1');
    $old=$input(['documento'=>'ABA']);$p->exec('UPDATE unidade_medida SET casas_decimais=0 WHERE id=1');$reject(static fn()=>$s->entry(1,$old,$key),ConflitoEdicaoException::class,'Precisão mudou depois do formulário');
    $reject(static fn()=>$s->entry(1,$input(['quantidade'=>'0.5']),$key),InvalidArgumentException::class,'Unidade inteira rejeita fração');$p->exec('UPDATE unidade_medida SET casas_decimais=2 WHERE id=1');
    $p->exec('UPDATE unidade_medida SET ativo=0 WHERE id=1');$reject(static fn()=>$form(),InvalidArgumentException::class,'Unidade inativa rejeitada');$p->exec('UPDATE unidade_medida SET ativo=1 WHERE id=1');
    foreach(['2026-11-18T17:01','2026-11-17T17:00','2026-02-30T12:00','2026-11-18 17:00','x',[]] as $date)
        $reject(static fn()=>$s->entry(1,$input(['documento'=>'DATA','ocorrencia'=>$date]),$key),InvalidArgumentException::class,'Data futura, retroativa ou inválida');
    $settings=['timezone'=>'America/Sao_Paulo','retroatividade_dias'=>2,'fechado_ate'=>null];
    $check(DadosMovimentacao::occurrence('2026-11-16T00:00',$clock(),$settings)==='2026-11-16 03:00:00','Limite configurado inclusivo e conversão UTC');
    $reject(static fn()=>DadosMovimentacao::occurrence('2026-11-15T23:59',$clock(),$settings),InvalidArgumentException::class,'Além do limite configurado');
    $settings['fechado_ate']='2026-11-17';$reject(static fn()=>DadosMovimentacao::occurrence('2026-11-17T12:00',$clock(),$settings),InvalidArgumentException::class,'Período fechado sem bypass por perfil');
    $reject(static fn()=>DadosMovimentacao::policy(['timezone'=>'UTC','retroatividade_dias'=>-1]),RuntimeException::class,'Configuração inválida falha fechada');
    // Documentos em outro insumo são permitidos; não é cadastro no MariaDB.
    $p->exec("INSERT INTO insumo VALUES(2,'ZERO-M3','Sem saldo',NULL,1,1,1,NULL,'2026-01-01')");
    $second=['_versao'=>$form(2)['version'],'insumo_id'=>'2','quantidade'=>'1','ocorrencia'=>'2026-11-18T17:00','documento'=>'NF-002','confirmar'=>'1'];
    $s->entry(1,$second,$key);$check($form(2)['selected']['saldo']==='1.0000','Mesmo documento em outro insumo');
    // Contrato futuro de estorno: marca original e insere compensação, só na fixture.
    $p->prepare("UPDATE movimentacao SET situacao='ESTORNADA' WHERE id=?")->execute([$id]);
    $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior,movimentacao_referencia_id) VALUES(1,1,'10.5000',-1,?,?,1,'MANUAL',1,'CONFIRMADA','24.0000','13.5000',?)")->execute([$clock(),$clock(),$id]);
    $check($form()['selected']['saldo']==='13.5000','Soma inclui original ESTORNADA e compensação uma vez');
    $reject(static fn()=>$s->entry(1,$v,$key),ConflitoEdicaoException::class,'Reenvio antigo continua inválido após estorno');
    $s->entry(1,$input(['documento'=>'NF- 001']),$key);$check($form()['selected']['saldo']==='14.5000','Documento de original estornada pode ter nova entrada confirmada');
    $reject(static fn()=>$p->prepare('UPDATE movimentacao SET quantidade=? WHERE id=?')->execute(['99',$id]),PDOException::class,'Trigger fixture protege imutabilidade');
    $reject(static fn()=>$p->prepare('DELETE FROM movimentacao WHERE id=?')->execute([$id]),PDOException::class,'Sem exclusão física');
    foreach(['SELECT id,codigo,nome,unidade_medida_id','INSERT INTO movimentacao','INSERT INTO auditoria'] as $fault){
        $v=$input(['documento'=>'FALHA']);$snap=snapshotM2Parte2($p);$p->falharSql=$fault;
        $reject(static fn()=>$s->entry(1,$v,$key),PDOException::class,'Falha antes/durante insert/auditoria');$p->falharSql=null;
        $check(!$p->inTransaction()&&snapshotM2Parte2($p)===$snap,'Rollback integral sem sucesso indevido');
    }
    // Falha depois da inserção e antes de concluir a auditoria.
    $v=$input(['documento'=>'FALHA-FINAL']);$snap=snapshotM2Parte2($p);
    $p->exec("CREATE TRIGGER falha_entrada BEFORE INSERT ON auditoria WHEN NEW.acao='ENTRADA_REGISTRADA' BEGIN SELECT RAISE(ABORT,'Falha isolada'); END");
    $reject(static fn()=>$s->entry(1,$v,$key),ConflitoEdicaoException::class,'Falha SQLite constraint traduzida');$check(snapshotM2Parte2($p)===$snap,'Rollback após INSERT movimento');$p->exec('DROP TRIGGER falha_entrada');
    $reject(static fn()=>$s->form(2,1,$key),DomainException::class,'Ator sem permissão');
    $p->exec('INSERT INTO cargo_permissao VALUES(2,6,NULL)');
    $v2=['_versao'=>$form(2,2)['version'],'insumo_id'=>'2','quantidade'=>'1','ocorrencia'=>'2026-11-18T17:00','documento'=>'OPERADOR','confirmar'=>'1'];
    $p->falharSql='insumo_custo';$op=$s->entry(2,$v2,$key);$view=$s->detail(2,$op);$p->falharSql=null;
    $check(!$view['money']&&!array_key_exists('custo_unitario',$view['movement']),'Operador registra sem ler ou revelar custos');
    $reject(static fn()=>$s->detail(2,$id),DomainException::class,'Detalhe alheio negado');
    $v2['_versao']=$form(2,2)['version'];$v2['documento']='VALOR';$v2['custo_unitario']='1';
    $reject(static fn()=>$s->entry(2,$v2,$key),DomainException::class,'Custo adulterado sem direito monetário');
    $stale=$input(['documento'=>'CONCORRENCIA-LOGICA']);$s->entry(1,$input(['documento'=>'PRIMEIRA']),$key);
    $reject(static fn()=>$s->entry(1,$stale,$key),ConflitoEdicaoException::class,'Dois formulários observam uma única sequência; não prova InnoDB');
    // RF008 preservado no mesmo esquema de teste.
    $creator=new InsumoService($p,$policy);$f=$creator->form(1,$key);
    $created=$creator->create(1,['_versao'=>$f['version'],'confirmar'=>'1','codigo'=>'RF008-M3','nome'=>'Cadastro fictício','categoria_id'=>'1','unidade_medida_id'=>'1','custo_unitario'=>'10','saldo_inicial'=>'2.50'],$key);
    $check($form($created['id'])['selected']['saldo']==='2.5000','Saldo inicial RF008 mantém contrato');
    $check(SaldoEstoqueService::after('1000.0000','500.0000',1)==='1500.0000','Exemplo ERS 1000+500=1500');
    $check(SaldoEstoqueService::after('0.0000','99999999999.9999',1)==='99999999999.9999','Limite DECIMAL(15,4)');
    $reject(static fn()=>SaldoEstoqueService::after('99999999999.9999','0.0001',1),InvalidArgumentException::class,'Overflow do saldo rejeitado');
    $reject(static fn()=>SaldoEstoqueService::after('0.0000','1.0000',-1),InvalidArgumentException::class,'Infraestrutura futura impede saldo negativo');
    $p->exec('DELETE FROM cargo_permissao WHERE cargo_id=1 AND permissao_id=6');$reject(static fn()=>$form(),DomainException::class,'Revogação de permissão revalidada');
    $check(DadosMovimentacao::id((string)PHP_INT_MAX)===PHP_INT_MAX,'BIGINT até o limite exato PHP');
    $reject(static fn()=>DadosMovimentacao::id('9223372036854775808'),InvalidArgumentException::class,'ID fora da capacidade inteira rejeitado');
    [$other,,$otherPolicy]=memoriaM3();$other->exec("INSERT INTO insumo VALUES(2,'ZERO-RF015','Zerado',NULL,1,1,1,NULL,'2026-01-01')");
    $query=new \Cogran\Services\InsumoConsultaService($other,$otherPolicy);
    $check($query->detail(1,2)['item']['situacao']['nivel']==='ZERADO','Saldo zero sem consumo permanece ruptura');
    movimentoM2($other,2,'5.0000',-1,'2026-11-18 19:59:00');
    $otherService=new MovimentacaoService($other,$otherPolicy,null,$clock);
    $check($otherService->form(1,1,$key)['selected']['saldo']==='7.5000','Consumo sintético ajusta saldo da fixture');
    $check($query->enrich([(new \Cogran\Repositories\InsumoConsultaRepository($other))->detail(1)],false,$clock())[1]['situacao']['nivel']==='REPOSICAO','Base elegível calcula PP');
    $f=$otherService->form(1,1,$key);$m=$otherService->entry(1,['_versao'=>$f['version'],'insumo_id'=>'1','quantidade'=>'20','ocorrencia'=>'2026-11-18T17:00','documento'=>'CLASSIFICACAO','confirmar'=>'1'],$key);
    $check($otherService->detail(1,$m)['stock']['situacao']['nivel']==='NORMAL','Entrada altera REPOSIÇÃO para NORMAL sem gravar nível');
    $other->exec('UPDATE unidade_medida SET casas_decimais=4 WHERE id=1');
    $maxInput=['_versao'=>$otherService->form(1,2,$key)['version'],'insumo_id'=>'2','quantidade'=>'99999999999.9999','ocorrencia'=>'2026-11-18T17:00','documento'=>'LIMITE-DECIMAL','confirmar'=>'1'];
    $maxId=$otherService->entry(1,$maxInput,$key);
    $check($otherService->form(1,2,$key)['selected']['saldo']==='99999999999.9999'&&(string)$other->query('SELECT quantidade FROM movimentacao WHERE id='.(int)$maxId)->fetchColumn()==='99999999999.9999','Quantidade máxima com quatro casas persiste exatamente e soma por strings');
    $maxInput['_versao']=$otherService->form(1,2,$key)['version'];$maxInput['quantidade']='0.0001';$maxInput['documento']='OVERFLOW';$snap=snapshotM2Parte2($other);
    $reject(static fn()=>$otherService->entry(1,$maxInput,$key),InvalidArgumentException::class,'Overflow após entrada no limite');
    $check(snapshotM2Parte2($other)===$snap,'Overflow sem registro nem auditoria de sucesso');
});
