<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<div class="page-heading m3-heading"><div class="m3-heading-body"><span class="m3-heading-icon"><?= \Cogran\Core\View::icon('search') ?></span><div><h1>Movimentação ou insumo não encontrado</h1><p>Confira o identificador informado e tente novamente.</p></div></div></div>
<section class="card user-form-card m3-card">
  <div class="feedback m3-notice" role="status"><?= \Cogran\Core\View::icon('info') ?><p>Não foi possível localizar o registro solicitado. Nenhuma movimentação foi registrada.</p></div>
  <div class="m3-actions">
    <a class="button primary" href="<?= $e($basePath.$path) ?>">Voltar à operação</a>
    <?php if(\Cogran\Services\AutorizacaoService::allows($permissions??[],'consultar_historico_movimentacoes','PROPRIAS')): ?><a class="button secondary" href="<?= $e($basePath) ?>/movimentacoes/historico">Consultar histórico</a><?php endif; ?>
  </div>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
