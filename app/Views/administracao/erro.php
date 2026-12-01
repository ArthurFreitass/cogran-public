<?php require dirname(__DIR__).'/layouts/cabecalho.php'; ?>
<div class="m9-shell"><section class="m9-panel m9-empty" role="alert"><?= \Cogran\Core\View::icon('shield') ?><h1>Não foi possível concluir</h1><p><?= $e($message) ?></p><a class="button secondary" href="<?= $e($basePath.$back) ?>">Voltar à consulta</a></section></div>
<?php require dirname(__DIR__).'/layouts/rodape.php'; ?>
