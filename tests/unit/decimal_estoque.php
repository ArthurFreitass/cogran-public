<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/app/Core/Autoload.php';
use Cogran\Services\{DecimalEstoque as D,DadosInsumo};
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks++;};
try{
    foreach(['0'=>'0','-0.0000'=>'0','12.50'=>'125000','-12.5'=>'-125000','0000.0001'=>'1'] as $v=>$expected)$check(D::scaled((string)$v)===$expected,'Escala e sinal');
    foreach([['3','-5','-2'],['-5','3','-2'],['5','-3','2'],['-3','5','2'],['-5','5','0'],['99999999999999999999','1','100000000000000000000']] as [$a,$b,$expected])$check(D::add($a,$b)===$expected,'Soma sem overflow');
    $check(D::mul('999999999999999','999999999999999')==='999999999999998000000000000001','Produto maior que inteiro nativo');
    $check(D::mul('-123','456')==='-56088'&&D::mul('0','999')==='0','Multiplicação com sinal/zero');
    $check(D::ratio('10000',3)===['value'=>'0.3333','aproximado'=>true],'Divisão sinaliza aproximação');
    $check(D::ratio('-10000',2)===['value'=>'-0.5000','aproximado'=>false],'Divisão exata negativa');
    $check(DadosInsumo::storedDecimal('5.0000',2)==='5.0000'&&DadosInsumo::storedDecimal('0.0000',0)==='0.0000','Precisão física desconsidera zeros de armazenamento');
    for($a=-23;$a<=23;$a+=7)for($b=-19;$b<=19;$b+=5){$check(D::add((string)$a,(string)$b)===(string)($a+$b),'Soma cruzada');$check(D::cmp((string)$a,(string)$b)===($a<=>$b),'Comparação cruzada');$check(D::mul((string)$a,(string)$b)===(string)($a*$b),'Produto cruzado');}
    foreach(['1e3','1.00001',1.5,[]] as $bad){$caught=false;try{D::scaled($bad);}catch(InvalidArgumentException $e){$caught=true;}$check($caught,'Origem inválida rejeitada');}
    echo "Decimais estoque: $checks verificações aprovadas.\n";
}catch(Throwable $e){fwrite(STDERR,'Decimais estoque: FALHA '.$e->getMessage()."\n");exit(1);}
