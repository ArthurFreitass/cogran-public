<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m2_parte2.php';
use Cogran\Services\{SituacaoEstoqueService as S,InsumoConsultaService,InsumoManutencaoService};
ensaioM2Parte2('RF015 classificação',static function($check,$reject):void{
    $params=['estoque_minimo'=>'5.0000','dias_seguranca'=>3,'prazo_reposicao_dias'=>7,'janela_analise_dias'=>5];
    // Consumo 10/5 => CMD 2, ES 6 e PP 20; prioridade zero > mínimo > PP.
    foreach(['25.0000'=>'NORMAL','20.0000'=>'REPOSICAO','5.0000'=>'CRITICO','4.9900'=>'CRITICO','0.0000'=>'ZERADO','-1.0000'=>'ZERADO'] as $saldo=>$level){$out=S::evaluate($saldo,$params,'10.0000');$check($out['nivel']===$level,'Limiar '.$saldo);$check($out['pp']['value']==='20.0000'&&$out['cmd']['value']==='2.0000','Fórmula ERS');}
    $check(S::evaluate('25.0000',$params,null)['nivel']==='INDEFINIDO','Consumo desconhecido não é zero');
    $z=S::evaluate('25.0000',$params,'0.0000');$check($z['nivel']==='NORMAL'&&$z['pp']['value']==='0.0000'&&strpos(implode(' ',$z['avisos']),'Sem consumo no período')!==false,'Zero fundamentado');
    $check(S::evaluate('25.0000',array_replace($params,['estoque_minimo'=>null]),'10.0000')['nivel']==='INDEFINIDO','Mínimo ausente');
    $check(S::evaluate('0.0000',[],null)['nivel']==='ZERADO','Zero prioritário mesmo sem parâmetros');
    $check(S::evaluate('5.0000',$params,null)['nivel']==='CRITICO','Mínimo suficiente para crítico sem PP');
    foreach(['prazo_reposicao_dias'=>null,'janela_analise_dias'=>0,'dias_seguranca'=>-1] as $f=>$v)$check(S::evaluate('25.0000',array_replace($params,[$f=>$v]),'10.0000')['pp']===null,'Parâmetro ausente/inválido não divide por zero');
    $check(S::evaluate('25.0000',$params,'-1.0000')['pp']===null,'Consumo negativo informado');
    $rational=['estoque_minimo'=>'0.0000','dias_seguranca'=>0,'prazo_reposicao_dias'=>1,'janela_analise_dias'=>3];
    $out=S::evaluate('0.3333',$rational,'1.0000');$check($out['nivel']==='REPOSICAO'&&$out['pp']['aproximado'],'Comparação racional sem arredondar PP');$check(S::evaluate('0.3334',$rational,'1.0000')['nivel']==='NORMAL','Acima do PP racional');
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoConsultaService($p,$policy);
    $check($s->detail(1,1)['item']['consumo_liquido']===null,'Nenhum CONSUMO desconhecido');
    $c=movimentoM2($p,2,'5.0000',-1,gmdate('Y-m-d H:i:s',time()-120));$d=$s->detail(1,1)['item'];$check($d['situacao']['nivel']==='REPOSICAO'&&$d['consumo_liquido']==='5.0000'&&$d['situacao']['pp']['value']==='22.0000','Atualiza ao confirmar consumo');
    $return=movimentoM2($p,3,'1.0000',1,gmdate('Y-m-d H:i:s',time()-60),$c);$check($s->detail(1,1)['item']['consumo_liquido']==='4.0000','Devolução vinculada reduz consumo');
    movimentoM2($p,3,'8.0000',1,gmdate('Y-m-d H:i:s',time()-60));$check($s->detail(1,1)['item']['consumo_liquido']==='4.0000','Devolução sem origem consumo não desconta');
    $p->exec("UPDATE movimentacao SET situacao='ESTORNADA' WHERE id=$return");movimentoM2($p,3,'1.0000',-1,gmdate('Y-m-d H:i:s',time()-50),$return,1,1,'CONFIRMADA',1);$check($s->detail(1,1)['item']['consumo_liquido']==='5.0000','Estorno referencia a devolução e recompõe consumo');
    $p->exec("UPDATE movimentacao SET situacao='ESTORNADA' WHERE id=$c");movimentoM2($p,2,'5.0000',1,gmdate('Y-m-d H:i:s',time()-40),$c,1,1,'CONFIRMADA',1);$check($s->detail(1,1)['item']['consumo_liquido']==='0.0000','Consumo líquido zero fundamentado por estorno');
    movimentoM2($p,2,'10.0000',-1,gmdate('Y-m-d H:i:s',time()+86400));$check($s->detail(1,1)['item']['consumo_liquido']==='0.0000','Consumo futuro não entra na janela');
    $p->exec('UPDATE movimentacao SET data_hora_ocorrencia='. $p->quote(gmdate('Y-m-d H:i:s',time()-3600)).' WHERE id=1');$check($s->detail(1,1)['item']['consumo_liquido']===null,'Janela sem cobertura suficiente permanece desconhecida');
    [$p,,$policy]=memoriaM2Parte2();$s=new InsumoConsultaService($p,$policy);movimentoM2($p,2,'5.0000',-1,gmdate('Y-m-d H:i:s',time()-60));$writer=new InsumoManutencaoService($p,$policy);$key='classificacao-ficticia';$f=$writer->form(1,1,'params',$key);$writer->save(1,1,'params',['_versao'=>$f['version'],'confirmar'=>'1','estoque_minimo'=>'8','vigencia_parametros'=>gmdate('Y-m-d')],$key);$check($s->detail(1,1)['item']['situacao']['nivel']==='CRITICO','Atualiza com parâmetro vigente');
    $check(InsumoConsultaService::vigente([['vigencia_inicio'=>'2026-01-01','vigencia_fim'=>null],['vigencia_inicio'=>'2026-02-01','vigencia_fim'=>null]],'2026-03-01')===null,'Histórico ambíguo não escolhe versão arbitrária');
});

/** Bordas da ERS e integração com datas/movimentos: dados exclusivamente sintéticos. */
ensaioM2Parte2('RF015 limites e vigências',static function($check,$reject):void{
    $params=['estoque_minimo'=>'5.0000','dias_seguranca'=>3,'prazo_reposicao_dias'=>7,'janela_analise_dias'=>5];
    // PP=20: uma unidade física imediatamente abaixo/acima nas precisões 0, 2 e 4.
    foreach([
        ['0','21','20','19','6','5','4'],
        ['2','20.01','20.00','19.99','5.01','5.00','4.99'],
        ['4','20.0001','20.0000','19.9999','5.0001','5.0000','4.9999']
    ] as [$precision,$abovePP,$atPP,$belowPP,$aboveMin,$atMin,$belowMin]){
        foreach([[$abovePP,'NORMAL'],[$atPP,'REPOSICAO'],[$belowPP,'REPOSICAO'],[$aboveMin,'REPOSICAO'],[$atMin,'CRITICO'],[$belowMin,'CRITICO']] as [$balance,$level])
            $check(S::evaluate($balance,$params,'10.0000')['nivel']===$level,'Precisão '.$precision.' saldo '.$balance.' -> '.$level);
    }
    $missing=S::evaluate('5.0000',array_replace($params,['estoque_minimo'=>null]),'10.0000');
    $check($missing['nivel']==='INDEFINIDO'&&$missing['texto']==='Parâmetro ausente','Sem mínimo não classifica crítico');
    $check(in_array('Estoque mínimo ausente.',$missing['avisos'],true),'Ausência de mínimo informada');
    foreach([[],['estoque_minimo'=>null],$params] as $p){
        $out=S::evaluate('0.0000',$p,null);
        $check($out['nivel']==='ZERADO'&&$out['texto']==='Zerado / ruptura','Zero sem consumo sempre tem precedência');
        $check($out['cmd']===null&&$out['pp']===null,'Zero não inventa CMD/PP');
    }
    $unknown=S::evaluate('12.5000',$params,null);
    $check($unknown['nivel']==='INDEFINIDO'&&$unknown['cmd']===null&&$unknown['pp']===null,'Ausência de base com saldo positivo');
    // Snapshots sintéticos coerentes, sem usar M3 nem tocar MariaDB.
    [$p,,$policy]=memoriaM2Parte2();
    $p->exec("UPDATE movimentacao SET saldo_posterior='12.5000' WHERE id=1");
    $p->exec("UPDATE insumo_parametro_reposicao SET dias_seguranca=3,prazo_reposicao_dias=7,janela_analise_dias=5 WHERE id=1");
    $register=static function(int $type,string $amount,int $sign,string $when,?int $reference=null,int $reversal=0)use($p):int{
        $before=(string)$p->query("SELECT COALESCE(SUM(sinal*quantidade),0) FROM movimentacao WHERE insumo_id=1 AND situacao IN('CONFIRMADA','ESTORNADA')")->fetchColumn();
        $scaled=\Cogran\Services\DecimalEstoque::add(\Cogran\Services\DecimalEstoque::scaled($before),\Cogran\Services\DecimalEstoque::mul(\Cogran\Services\DecimalEstoque::scaled($amount),(string)$sign));
        $after=\Cogran\Services\DecimalEstoque::format($scaled);
        $p->prepare("INSERT INTO movimentacao(insumo_id,tipo_movimentacao_id,quantidade,sinal,data_hora_ocorrencia,data_hora_registro,usuario_id,origem_registro,eh_estorno,situacao,saldo_anterior,saldo_posterior,movimentacao_referencia_id) VALUES(1,?,?,?,?,?,1,'MANUAL',?,'CONFIRMADA',?,?,?)")->execute([$type,$amount,$sign,$when,$when,$reversal,$before,$after,$reference]);
        return (int)$p->lastInsertId();
    };
    $past=gmdate('Y-m-d H:i:s',time()-30*86400);$now=gmdate('Y-m-d H:i:s');
    $register(1,'37.5000',1,$past); // Estoque inicial total 50, janela coberta.
    $reader=new InsumoConsultaService($p,$policy);
    $check($reader->detail(1,1)['item']['consumo_liquido']===null,'Entrada antiga não comprova consumo zero');
    $consumption=$register(2,'10.0000',-1,$now);
    $normal=$reader->detail(1,1)['item'];
    $check(\Cogran\Services\DecimalEstoque::scaled((string)$normal['saldo'])==='400000'&&$normal['situacao']['nivel']==='NORMAL'&&$normal['situacao']['pp']['value']==='20.0000','Movimento gera NORMAL com saldo40/PP20');
    // Uma alteração futura de mínimo muda o nível só quando vigente.
    $writer=new InsumoManutencaoService($p,$policy);$key='fixture-vigencia-classificacao';$future=gmdate('Y-m-d',time()+86400);
    $form=$writer->form(1,1,'params',$key);$moves=snapshotM2Parte2($p)['movimentacao'];
    $writer->save(1,1,'params',['_versao'=>$form['version'],'confirmar'=>'1','estoque_minimo'=>'50','vigencia_parametros'=>$future],$key);
    $check($writer->form(1,1,'params',$key)['values']['estoque_minimo']==='50','Formulário identifica último cadastro futuro');
    $check($reader->detail(1,1)['item']['situacao']['nivel']==='NORMAL','Versão futura não antecipa nível crítico');
    $repo=new \Cogran\Repositories\InsumoConsultaRepository($p);
    $atFuture=$reader->enrich([$repo->detail(1)],false,$future.' 12:00:00')[1];
    $check($atFuture['situacao']['nivel']==='CRITICO'&&$atFuture['parametros']['estoque_minimo']==='50.0000','Parâmetro vigente futuro muda classificação');
    $check(snapshotM2Parte2($p)['movimentacao']===$moves,'Versionar parâmetro preserva os movimentos');
    // Volta a avaliar o instante real, anterior ao mínimo futuro.
    foreach([['20.0000','20','REPOSICAO'],['15.0000','5','CRITICO'],['5.0000','0','ZERADO']] as [$amount,$balance,$level]){
        $register(2,$amount,-1,$now);$item=$reader->detail(1,1)['item'];
        $check(\Cogran\Services\DecimalEstoque::scaled((string)$item['saldo'])===\Cogran\Services\DecimalEstoque::scaled($balance)&&$item['situacao']['nivel']===$level,'Movimento atualiza saldo/nível '.$level);
    }
    // Estornos compensatórios recompõem saldo e comprovam consumo líquido zero.
    $rows=$p->query("SELECT id,quantidade FROM movimentacao WHERE tipo_movimentacao_id=2 AND eh_estorno=0 ORDER BY id")->fetchAll();
    foreach($rows as $row){
        $p->prepare("UPDATE movimentacao SET situacao='ESTORNADA' WHERE id=?")->execute([$row['id']]);
        $register(2,$row['quantidade'],1,$now,(int)$row['id'],1);
    }
    $zero=$reader->detail(1,1)['item'];
    $check(\Cogran\Services\DecimalEstoque::scaled((string)$zero['saldo'])==='500000'&&$zero['consumo_liquido']==='0.0000','Compensações comprovam consumo zero e saldo restaurado');
    $check($zero['situacao']['cmd']['value']==='0.0000'&&$zero['situacao']['pp']['value']==='0.0000'&&$zero['situacao']['nivel']==='NORMAL','CMD zero: ES e PP zero sem confundir com ausência');
    $check(strpos(implode(' ',$zero['situacao']['avisos']),'Sem consumo no período')!==false,'Zero fundamentado tem mensagem própria');
    $check((int)$p->query("SELECT COUNT(*) FROM movimentacao WHERE CAST(saldo_posterior AS NUMERIC)<>CAST(saldo_anterior AS NUMERIC)+sinal*CAST(quantidade AS NUMERIC)")->fetchColumn()===0,'Snapshots dos movimentos sintéticos coerentes');
});
