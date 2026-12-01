<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/usuarios">Usuários</a> <span>/</span> Redefinir senha</p>
<div class="page-heading"><div><h1>Redefinir senha</h1><p>Gere um acesso provisório para outra conta.</p></div><a class="button secondary" href="<?= $e($basePath) ?>/usuarios">Voltar à listagem</a></div>
<section class="card user-form-card">
<?php if(isset($error)): ?><div class="feedback error" id="reset-erro" role="alert"><?= $e($error) ?></div><?php endif; ?>
<?php if(!empty($conflict)): ?>
<a class="button primary" href="<?= $e($basePath) ?>/usuarios/redefinir-senha?id=<?= (int)$targetId ?>">Reabrir a confirmação</a>
<?php else: ?>
<div class="card-heading"><h2><?= $e($target['nome']) ?></h2><p><?= $e($target['cargo_nome']) ?> · Conta <?= $target['ativo']?'ativa':'inativa' ?></p></div>
<div class="feedback" role="status">A senha atual deixará de funcionar e todas as sessões abertas desta conta serão revogadas. O próximo login exigirá troca da senha provisória.</div>
<p class="form-hint">A operação não ativa contas, não altera cargos e não remove bloqueios de autenticação. Entregue a provisória somente por um canal seguro aprovado.</p>
<form method="post" action="<?= $e($basePath) ?>/usuarios/redefinir-senha?id=<?= (int)$target['id'] ?>" data-loading-form>
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>"><input type="hidden" name="_versao" value="<?= $e($version) ?>">
<div class="field"><label for="confirmar"><input id="confirmar" type="checkbox" name="confirmar" value="1" required <?= isset($error)?'aria-describedby="reset-erro"':'' ?>> Confirmo a redefinição e a revogação das sessões desta conta.</label></div>
<button class="button primary" type="submit"><span data-button-label>Gerar senha provisória</span></button>
</form><?php endif; ?>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
