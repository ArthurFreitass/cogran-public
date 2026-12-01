<?php
use Cogran\Services\{TrilhaTratamento,AutorizacaoService,AlertaService};
$m7Page=true;require __DIR__.'/../layouts/cabecalho.php';
$fmt=[\Cogran\Services\ApresentacaoIndicadores::class,'number'];
$date=static fn($d):string=>$d===null?'Não disponível':(new DateTimeImmutable($d))->format('d/m/Y');
$labels=['NORMAL'=>'Normal','REPOSICAO'=>'Reposição','CRITICO'=>'Crítico','ZERADO'=>'Ruptura','INDEFINIDO'=>'Indefinido'];
$csrf=\Cogran\Middleware\CsrfMiddleware::token();
?>
<div class="m7-shell">
<nav class="m7-tabs" aria-label="Gestão e planejamento"><a href="<?= $e($basePath) ?>/dashboard" <?= $mode==='dashboard'?'aria-current="page"':'' ?>>Visão geral</a><a href="<?= $e($basePath) ?>/alertas" <?= $mode==='alertas'?'aria-current="page"':'' ?>>Central de alertas</a><?php if(array_key_exists('visualizar_dashboard',$permissions)&&$permissions['visualizar_dashboard']===null&&AutorizacaoService::allows($permissions,'consultar_insumos')): ?><a href="<?= $e($basePath) ?>/cronograma" <?= $mode==='cronograma'?'aria-current="page"':'' ?>>Planejamento de estoque</a><?php endif; ?></nav>
<?php if(is_string($_SESSION['m4_feedback']??null)): ?><p class="m7-feedback" role="status"><?= $e($_SESSION['m4_feedback']) ?></p><?php unset($_SESSION['m4_feedback']);endif; ?>
