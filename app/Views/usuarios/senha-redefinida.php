<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/usuarios">Usuários</a> <span>/</span> Senha redefinida</p>
<div class="page-heading"><div><h1>Senha redefinida</h1><p>Conta ID <?= (int)$reset['id'] ?>: troca obrigatória no próximo login.</p></div></div>
<section class="card user-form-card" data-one-time-secret>
<div class="card-heading"><h2>Entregue o acesso com segurança</h2><p>Esta resposta exibe a provisória uma única vez. Não atualize nem reenvie o formulário. Após sair, ela não poderá ser consultada.</p></div>
<div class="feedback" role="status">A credencial foi atualizada e as sessões anteriores foram revogadas.</div>
<div class="field"><label for="senha-provisoria">Senha provisória</label><div class="input-wrap"><input id="senha-provisoria" type="password" readonly value="<?= $e($reset['provisoria']) ?>" data-secret-value autocomplete="off" spellcheck="false"><button type="button" class="password-toggle" data-password-toggle="senha-provisoria" data-secret-toggle aria-label="Mostrar senha" aria-pressed="false"><?= \Cogran\Core\View::icon('eye') ?></button></div></div>
<p class="form-hint" data-secret-status role="status">Use somente um canal seguro aprovado. Não registre a senha em relatórios, capturas, mensagens públicas ou no GitHub.</p>
<a class="button primary" href="<?= $e($basePath) ?>/usuarios">Concluir e voltar à listagem</a>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
