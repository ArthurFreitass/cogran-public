<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/support/memoria_m2_parte2.php';
use Cogran\Services\InsumoConsultaService;
final class ContadorConsultaM2 extends PDOStatement
{
    public static int $executions=0;
    protected function __construct(){}
    public function execute(?array $params=null):bool{self::$executions++;return parent::execute($params);}
}
ensaioM2Parte2('RF009 desempenho local',static function($check):void{
    [$p,,$policy]=memoriaM2Parte2();$p->beginTransaction();$q=$p->prepare("INSERT INTO insumo VALUES(?,?,?,NULL,1,1,1,NULL,'2026-01-01')");for($n=2;$n<=5000;$n++)$q->execute([$n,sprintf('PERF-%04d',$n),'Ensaio desempenho material '.sprintf('%04d',$n)]);$p->commit();
    $p->setAttribute(PDO::ATTR_STATEMENT_CLASS,[ContadorConsultaM2::class]);$s=new InsumoConsultaService($p,$policy);$times=[];
    for($n=0;$n<6;$n++){ContadorConsultaM2::$executions=0;$start=hrtime(true);$page=$s->search(1,['nome'=>'desempenho material','pagina'=>'2']);$ms=(hrtime(true)-$start)/1e6;if($n)$times[]=$ms;$check($page['total']===4999&&count($page['items'])===20,'Pesquisa parcial paginada com 5.000 insumos');$check(ContadorConsultaM2::$executions<=12,'Quantidade de consultas constante, sem N+1');}
    sort($times);$check(max($times)<2000,'Ensaio local abaixo de 2s');$start=hrtime(true);$stock=$s->search(1,['nivel'=>'ZERADO']);$stockMs=(hrtime(true)-$start)/1e6;$check($stock['total']===4999,'Filtro por classificação em lote');
    printf("PHP %s / SQLite %s / memória / Windows; 5 amostras aquecidas: mediana %.2f ms, máximo %.2f ms; filtro nível %.2f ms. Sem concorrência, rede ou volume representativo de movimentos; NÃO comprova MariaDB <=2s.\n",PHP_VERSION,$p->query('SELECT sqlite_version()')->fetchColumn(),$times[2],max($times),$stockMs);
});
