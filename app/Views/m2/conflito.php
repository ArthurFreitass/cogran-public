<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<div class="page-heading"><div><h1>Confira os dados atuais</h1><p>Esta operação não foi repetida.</p></div></div>
<section class="card user-form-card"><div class="card-heading"><h2>Formulário desatualizado</h2></div><div class="feedback error" role="alert"><?= $e($error) ?></div><a class="button primary" href="<?= $e($basePath.$returnPath) ?>">Reabrir com os dados atuais</a></section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
