<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/support/memoria_m1.php';
require dirname(__DIR__,2).'/scripts/lib/RecuperacaoAdmin.php';
require dirname(__DIR__,2).'/scripts/lib/ProtocoloRecuperacao.php';
$checks=0;
$check=static function($ok)use(&$checks){if(!$ok)throw new RuntimeException('Protocolo isolado falhou.');$checks++;};
$new=bin2hex(random_bytes(16));
$snapshot=static function($p){$out=[];foreach(['usuario','sessao','senha_historico','auditoria'] as $t)$out[$t]=$p->query('SELECT * FROM '.$t)->fetchAll();return $out;};
$cases=[
    ['abc',null,'ENTRADA'],[json_encode(['id'=>'999']),null,'SELECAO'],
    [json_encode(['id'=>'1']),false,'ENTRADA'],
    [json_encode(['id'=>'1']),json_encode(['senha'=>'','confirmacao'=>'','aprovacao'=>'REDEFINIR 1']),'VAZIA'],
    [json_encode(['id'=>'1']),json_encode(['senha'=>$new,'confirmacao'=>'divergente','aprovacao'=>'REDEFINIR 1']),'DIVERGENTE'],
    [json_encode(['id'=>'1']),json_encode(['senha'=>$new,'confirmacao'=>$new,'aprovacao'=>'']),'CANCELADO'],
    [json_encode(['id'=>'1']),json_encode(['senha'=>'curta','confirmacao'=>'curta','aprovacao'=>'REDEFINIR 1']),'POLITICA'],
    [json_encode(['id'=>[]]),null,'SELECAO'],
];
foreach($cases as [$selection,$input,$expected]){
    [$p,$old,$policy]=memoriaM1();$before=$snapshot($p);$queue=[$selection,$input];$out=[];
    $status=ProtocoloRecuperacao::executar(static function()use(&$queue){return array_shift($queue);},static function($m)use(&$out){$out[]=$m;},static fn()=>new RecuperacaoAdmin($p,$policy));
    $check($status===1 && end($out)['codigo']===$expected);
    $check($before===$snapshot($p));$check(strpos(json_encode($out),$new)===false);
}
[$p,$old,$policy]=memoriaM1();
foreach(['sucesso','reutilizada','transacao','banco'] as $case){
    $secret=$case==='reutilizada'?$old:($case==='transacao'?bin2hex(random_bytes(16)):$new);$queue=[json_encode(['id'=>'1']),json_encode(['senha'=>$secret,'confirmacao'=>$secret,'aprovacao'=>'REDEFINIR 1'])];$out=[];
    $p->falharSql=$case==='transacao'?'INSERT INTO auditoria':null;$before=$snapshot($p);
    $status=ProtocoloRecuperacao::executar(static function()use(&$queue){return array_shift($queue);},static function($m)use(&$out){$out[]=$m;},static function()use($p,$policy,$case,$new){if($case==='banco')throw new RuntimeException($new);return new RecuperacaoAdmin($p,$policy);});
    $p->falharSql=null;
    $check(strpos(json_encode($out),$new)===false && strpos(json_encode($out),$old)===false && strpos(json_encode($out),$secret)===false);
    if($case==='sucesso'){$check($status===0 && end($out)['etapa']==='sucesso');}
    else {$check($status===1);$check($before===$snapshot($p));$check(end($out)['codigo']===['reutilizada'=>'REUTILIZADA','transacao'=>'TRANSACAO','banco'=>'BANCO'][$case]);}
}
echo 'Protocolo CLI: '.$checks.' verificações aprovadas, SQLite em memória.'.PHP_EOL;
