<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/usuarios">Usuários</a> <span>/</span> Cadastro</p>
<div class="page-heading"><div><h1>Cadastrar usuário</h1><p>Crie uma conta com o cargo e os dados necessários ao acesso.</p></div><a class="button secondary" href="<?= $e($basePath) ?>/usuarios">Voltar à listagem</a></div>
<section class="card user-form-card">
  <div class="card-heading"><h2>Identificação e acesso</h2><p>A conta será criada ativa e exigirá troca da senha provisória no primeiro acesso.</p></div>
  <?php if(isset($error)): ?><div class="feedback error" id="cadastro-erro" role="alert"><?= $e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= $e($basePath) ?>/usuarios" data-loading-form>
    <input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>">
    <?php require __DIR__ . '/campos.php'; ?>
    <div class="feedback"><strong>Senha provisória gerada automaticamente</strong><p>Ela será apresentada somente após o cadastro. Entregue-a por um canal seguro aprovado pela equipe. Não a coloque em relatórios ou mensagens públicas.</p></div>
    <?php if(!$roles): ?><p role="status">Não há cargos ativos que seu perfil possa atribuir.</p><?php endif; ?>
    <button class="button primary" type="submit" <?= !$roles?'disabled':'' ?>><span data-button-label>Cadastrar usuário</span></button>
  </form>
</section>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
