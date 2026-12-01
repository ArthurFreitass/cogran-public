<?php require __DIR__.'/comum.php'; ?>
<section class="m7-card m7-empty"><span class="m7-empty-icon"><?= \Cogran\Core\View::icon('info') ?></span><h1>Não foi possível exibir esta análise</h1><p role="alert"><?= $e($message) ?></p><a class="button secondary" href="<?= $e($basePath) ?>/dashboard">Voltar à visão geral</a></section></div>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
