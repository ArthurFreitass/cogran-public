<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/usuarios">Usuários</a> <span>/</span> Cadastro concluído</p>
<div class="page-heading"><div><h1>Usuário cadastrado</h1><p>A conta está ativa e a troca de senha será obrigatória no primeiro acesso.</p></div></div>
<section class="card user-form-card">
  <div class="card-heading"><h2>Entregue o acesso com segurança</h2><p>Esta senha não poderá ser consultada novamente. Saia desta página após a entrega; não atualize nem reenvie o formulário.</p></div>
  <div class="field"><label for="usuario-criado">Identificador de login</label><div class="input-wrap"><input id="usuario-criado" readonly value="<?= $e($created['login']) ?>" autocomplete="off"></div></div>
  <div class="field"><label for="senha-provisoria">Senha provisória</label><div class="input-wrap"><input id="senha-provisoria" type="password" readonly value="<?= $e($created['provisoria']) ?>" autocomplete="off"><button type="button" class="password-toggle" data-password-toggle="senha-provisoria" aria-label="Mostrar senha" aria-pressed="false"><?= \Cogran\Core\View::icon('eye') ?></button></div></div>
  <p class="form-hint">Use um canal seguro aprovado. Não envie a senha em relatórios, logs, capturas ou no GitHub.</p>
  <a class="button primary" href="<?= $e($basePath) ?>/usuarios">Concluir e voltar à listagem</a>
</section>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
