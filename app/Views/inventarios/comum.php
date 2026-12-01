<?php
use Cogran\Core\View;
use Cogran\Services\AutorizacaoService;
use Cogran\Middleware\CsrfMiddleware;
$labels=['QUINZENAL'=>'Quinzenal','EXTRAORDINARIO'=>'Extraordinário','ABERTO'=>'Aberto','EM_CONTAGEM'=>'Em contagem','ENCERRADO'=>'Encerrado','CANCELADO'=>'Cancelado','TODOS'=>'Todos os insumos','CATEGORIA'=>'Categoria','LISTA'=>'Lista de insumos','SEM_DIVERGENCIA'=>'Sem divergência','DENTRO'=>'Dentro da tolerância','FORA'=>'Fora da tolerância','NAO_CONTADO'=>'Não contado','EM_TRATAMENTO'=>'Em tratamento','TRATADA'=>'Tratada','PENDENTE'=>'Pendente','APROVADO'=>'Aprovado','REJEITADO'=>'Rejeitado','NENHUMA'=>'Sem tolerância configurada','QUANTIDADE'=>'Tolerância em quantidade','PERCENTUAL'=>'Tolerância percentual'];
$label=static fn($v):string=>$v===null?'Não iniciado':($labels[$v]??(string)$v);
$local=static fn($v):string=>$v===null?'—':(new \DateTimeImmutable((string)$v,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i:s');
$quantityInput=static fn($v):string=>$v===null?'':(str_contains((string)$v,'.')?rtrim(rtrim((string)$v,'0'),'.'):(string)$v);
$hidden=static function(string $name,string $value)use($e):void{echo '<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';};
?>
<nav class="m4-nav" aria-label="Controle de inventário">
  <a class="button secondary" href="<?= $e($basePath) ?>/inventarios"><?= View::icon('inventory') ?>Inventários</a>
  <a class="button secondary" href="<?= $e($basePath) ?>/inventarios/historico"><?= View::icon('history') ?>Histórico</a>
  <?php if(AutorizacaoService::allows($permissions,'consultar_divergencias')): ?><a class="button secondary" href="<?= $e($basePath) ?>/inventarios/divergencias"><?= View::icon('search') ?>Divergências</a><?php endif; ?>
  <a class="button secondary" href="<?= $e($basePath) ?>/ajustes"><?= View::icon('settings') ?>Solicitações de ajuste</a>
</nav>
<?php if(is_string($_SESSION['m4_feedback']??null)): ?><p class="m4-notice" role="status"><?= $e($_SESSION['m4_feedback']) ?></p><?php unset($_SESSION['m4_feedback']);endif; ?>
