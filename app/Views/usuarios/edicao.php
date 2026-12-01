<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/usuarios">Usuários</a> <span>/</span> Edição</p>
<div class="page-heading"><div><h1>Editar usuário</h1><p>Atualize os dados administrativos da conta selecionada.</p></div><a class="button secondary" href="<?= $e($basePath) ?>/usuarios">Voltar à listagem</a></div>
<section class="card user-form-card">
<div class="card-heading"><h2>Identificação e cargo</h2><p>Senha e situação da conta não são alteradas nesta tela.</p></div>
<?php if(isset($error)): ?><div class="feedback error" id="cadastro-erro" role="alert"><?= $e($error) ?></div><?php endif; ?>
<?php if(!empty($conflict)): ?>
<a class="button primary" href="<?= $e($basePath) ?>/usuarios/editar?id=<?= (int)$targetId ?>">Reabrir com os dados atuais</a>
<?php else: ?>
<form method="post" action="<?= $e($basePath) ?>/usuarios/editar?id=<?= (int)$values['id'] ?>" data-loading-form>
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>">
<input type="hidden" name="_versao" value="<?= $e($version) ?>">
<?php require __DIR__ . '/campos.php'; ?>
<?php if($loginLocked): ?><p class="form-hint" id="login-vinculado">O login é preservado porque a conta possui registros vinculados.</p><?php endif; ?>
<button class="button primary" type="submit"><span data-button-label>Salvar alterações</span></button>
</form>
<?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
