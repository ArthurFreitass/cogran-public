<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<p class="breadcrumb">Minha conta <span>/</span> Segurança</p>
<div class="page-heading"><div><h1>Alterar senha</h1><p>Proteja seu acesso ao controle de insumos.</p></div><span class="badge"><?= \Cogran\Core\View::icon('shield') ?>Segurança da conta</span></div>
<section class="card password-card">
  <div class="card-heading"><h2><?= $user->trocaObrigatoria ? 'Defina sua senha pessoal' : 'Atualize sua senha' ?></h2><p><?= $user->trocaObrigatoria ? 'Antes de continuar, substitua a senha provisória.' : 'Após a alteração, todas as suas sessões serão encerradas.' ?></p></div>
  <?php if (isset($error)): ?><div class="feedback error" role="alert"><?= $e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= $e($basePath) ?>/alterar-senha" data-loading-form>
    <input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>">
    <?php foreach ([['senha_atual','Senha atual','current-password'],['nova_senha','Nova senha','new-password'],['confirmacao','Confirme a nova senha','new-password']] as [$name,$label,$autocomplete]): ?>
    <div class="field"><label for="<?= $name ?>"><?= $label ?></label><div class="input-wrap"><?= \Cogran\Core\View::icon('lock') ?><input type="password" name="<?= $name ?>" id="<?= $name ?>" autocomplete="<?= $autocomplete ?>" maxlength="72" required <?= $name === 'nova_senha' ? 'aria-describedby="password-help"' : '' ?>><button type="button" class="password-toggle" data-password-toggle="<?= $name ?>" aria-label="Mostrar senha" aria-pressed="false"><?= \Cogran\Core\View::icon('eye') ?></button></div></div>
    <?php endforeach; ?>
    <p id="password-help" class="form-hint">Use pelo menos <?= (int) $policy['senha_minima'] ?> caracteres e no máximo 72 bytes UTF-8. Evite senhas comuns ou repetitivas e as últimas <?= (int) $policy['historico_senhas'] ?> senhas. Caracteres acentuados contam como um caractere, mas podem ocupar mais de um byte.</p>
    <button class="button primary" type="submit"><span data-button-label>Salvar nova senha</span> →</button>
  </form>
</section>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
