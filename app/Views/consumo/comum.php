<?php
use Cogran\Services\{AutorizacaoService,TrilhaTratamento};
$label=static fn($v):string=>['REGISTRADO'=>'Registrado','CONFIRMADO'=>'Confirmado','SUBSTITUIDO'=>'Substituído','ANULADO'=>'Anulado'][$v??'']??'Situação histórica';
$local=static fn($v):string=>$v===null?'Ainda não informado':TrilhaTratamento::date($v);
$hidden=static function(string $name,string $value)use($e):void{echo '<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';};
$number=static fn($n,?int $places=null,string $unit=''):string=>$n===null?'Não disponível':TrilhaTratamento::number((string)$n,$places,$unit);
?>
<nav class="m4-nav" aria-label="Produção e consumo">
<a class="button secondary" href="<?= $e($basePath) ?>/consumo">Produção e consumo</a>
<?php if(AutorizacaoService::allows($permissions,'registrar_producao')): ?><a class="button secondary" href="<?= $e($basePath) ?>/consumo/producao/nova">Registrar produção</a><?php endif; ?>
<?php if(AutorizacaoService::allows($permissions,'consultar_consumo','CONSUMO')): ?><a class="button secondary" href="<?= $e($basePath) ?>/consumo/comparar">Comparar consumo</a><?php endif; ?>
<?php if(AutorizacaoService::allows($permissions,'configurar_parametros_consumo')): ?><a class="button secondary" href="<?= $e($basePath) ?>/consumo/efetivo">Registrar efetivo</a><a class="button secondary" href="<?= $e($basePath) ?>/consumo/revisao">Apoiar revisão</a><?php endif; ?>
</nav>
<?php if(is_string($_SESSION['m4_feedback']??null)): ?><p class="m4-notice" role="status"><?= $e($_SESSION['m4_feedback']) ?></p><?php unset($_SESSION['m4_feedback']);endif; ?>
