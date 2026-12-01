<?php
declare(strict_types=1);
require __DIR__.'/../support/memoria_m5.php';
use Cogran\Services\{ParametroConsumoService,CalculadoraConsumo};
$checks=0;$check=static function(bool $ok,string $why)use(&$checks):void{if(!$ok)throw new RuntimeException($why);$checks++;};
$snapshot=static function(PDO $p):array{$out=[];foreach(['parametro_consumo','parametro_consumo_faixa','calculo_consumo','movimentacao','auditoria'] as $t)$out[$t]=$p->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out;};
[$p,,$policy]=memoriaM5();$s=new ParametroConsumoService($p,$policy);$key=bin2hex(random_bytes(24));
$s->save(1,1,m5ParameterInput($s,1,1,$key,['fator'=>'0.01','vigencia_inicio'=>'2026-11-21']),$key);
$s->save(1,1,m5ParameterInput($s,1,1,$key,['fator'=>'0.02','vigencia_inicio'=>'2026-11-22']),$key);
$range=static fn(string $min,string $max,string $factor='0.01'):array=>['min'=>$min,'max'=>$max,'fator'=>$factor];
$valid=[$range('0.00','2.00'),$range('2.00','3.00','0.02'),$range('3.00','','0.03')];
$invalid=[
 'lacuna relatada'=>[$range('0.00','2.00'),$range('2.50','3.00','0.02'),$range('3.00','','0.03')],
 'sobreposição'=>[$range('0','2.5'),$range('2','3'),$range('3','')],
 'limites iguais'=>[$range('0','0')],
 'limite invertido'=>[$range('2','1')],
 'lacuna intermediária'=>[$range('0','1'),$range('1','2'),$range('2.5','3'),$range('3','')],
 'aberta não final'=>[$range('0',''),$range('2','')],
 'ordem invertida'=>[$range('2','3'),$range('0','2')],
 'precisão de peso excedida'=>[$range('0','2.0001'),$range('2.0001','')],
 'fator negativo'=>[$range('0','2','-0.01'),$range('2','')],
 'sem faixas'=>[]
];
foreach($invalid as $name=>$ranges){
 $before=$snapshot($p);$rejected=false;
 try{$s->save(1,1,m5ParameterInput($s,1,1,$key,['modelo'=>'C','fator'=>'','vigencia_inicio'=>'2026-11-23','faixas'=>$ranges]),$key);}catch(InvalidArgumentException $e){$rejected=true;}
 $check($rejected,'Recusar '.$name);$check($snapshot($p)===$before,'Sem persistência/vigência/estoque/auditoria: '.$name);
}
$id=$s->save(1,1,m5ParameterInput($s,1,1,$key,['modelo'=>'C','fator'=>'','vigencia_inicio'=>'2026-11-23','faixas'=>$valid]),$key);
$history=$s->history(1,1)['history'];$check(count($history)===3,'Faixas contínuas criam versão');
$check($history[1]['vigencia_fim']==='2026-11-22'&&$history[2]['vigencia_fim']===null,'Vigência anterior fecha só no sucesso');
$check($history[2]['faixas'][2]['peso_medio_max']===null,'Última faixa aberta preservada');
$parameter=$history[2];$prod=['quantidade_aves'=>'100','peso_medio'=>'2.000','peso_total'=>'200','base_peso'=>'PROCESSADO'];
$check(CalculadoraConsumo::calculate($prod,$parameter,2)['resultado']==='2.0000','Limite2 pertence à segunda faixa');
$check(CalculadoraConsumo::calculate(array_replace($prod,['peso_medio'=>'3.000']),$parameter,2)['resultado']==='3.0000','Limite3 pertence à última faixa');
$check(CalculadoraConsumo::calculate(array_replace($prod,['peso_medio'=>'1.999']),$parameter,2)['resultado']==='1.0000','Abaixo do limite2 pertence à primeira');
$equivalent=[$range('0','2,00'),$range('2.000','3.0'),$range('3,000','')];
$s->save(1,1,m5ParameterInput($s,1,1,$key,['modelo'=>'C','fator'=>'','vigencia_inicio'=>'2026-11-24','faixas'=>$equivalent]),$key);$check(count($s->history(1,1)['history'])===4,'Decimais equivalentes/virgula adjacentes aceitos');
$finite=[$range('1','2'),$range('2','3')];
$s->save(1,1,m5ParameterInput($s,1,1,$key,['modelo'=>'C','fator'=>'','vigencia_inicio'=>'2026-11-25','faixas'=>$finite]),$key);$check(count($s->history(1,1)['history'])===5,'Última faixa finita também permitida, sem regra institucional presumida');
foreach([['A','2026-11-26'],['B','2026-11-27'],['D','2026-11-28']] as [$model,$date]){
 $pid=$s->save(1,1,m5ParameterInput($s,1,1,$key,['modelo'=>$model,'fator'=>'0.000001','vigencia_inicio'=>$date,'base_quantidade_fixa'=>$model==='D'?'LOTE':'','faixas'=>[]]),$key);
 $row=$p->query('SELECT fator FROM parametro_consumo WHERE id='.(int)$pid)->fetchColumn();$check($row==='0.000001','Modelo '.$model.' preserva fator seis casas');
}
$check((int)$p->query('SELECT COUNT(*) FROM calculo_consumo')->fetchColumn()===0,'Cadastro de parâmetro não calcula consumo');
$check((int)$p->query('SELECT COUNT(*) FROM movimentacao')->fetchColumn()===1,'Livro sintético inicial inalterado');
echo "RF033 faixas: $checks verificações aprovadas em SQLite isolado.\n";
