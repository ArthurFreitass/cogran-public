<?php require __DIR__.'/../layouts/cabecalho.php';require __DIR__.'/comum.php'; ?>
<section class="card m4-card empty-state"><h1><?= (int)$status===503?'Inventário aguarda liberação':'Operação não concluída' ?></h1><p role="alert"><?= $e($message) ?></p><p>Reabra a consulta para verificar a situação atual antes de uma nova confirmação.</p><a class="button secondary" href="<?= $e($basePath) ?>/inventarios">Consultar inventários</a><a class="button secondary" href="<?= $e($basePath) ?>/ajustes">Consultar solicitações</a></section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
