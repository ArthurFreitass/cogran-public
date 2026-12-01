<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<section class="m8-shell m8-error" role="alert"><span class="eyebrow">RELATÓRIOS</span><h1>Não foi possível emitir esta análise</h1><p><?= $e($message) ?></p><a class="button secondary" href="<?= $e($basePath) ?>/relatorios">Voltar aos relatórios</a></section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
