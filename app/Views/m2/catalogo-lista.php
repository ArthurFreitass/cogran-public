<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<div class="page-heading"><div><h1><?= $e($title) ?></h1><p>Catálogo dinâmico para o cadastro de insumos.</p></div><a class="button primary" href="<?= $e($basePath.$path) ?>/novo">Novo cadastro</a></div>
<?php if(isset($_SESSION['m2_feedback'])): ?><div class="feedback" role="status"><?= $e($_SESSION['m2_feedback']) ?></div><?php unset($_SESSION['m2_feedback']);endif; ?>
<section class="card users-card">
<div class="card-heading"><h2>Registros do catálogo</h2></div>
<form class="m2-search" method="get" action="<?= $e($basePath.$path) ?>"><div class="field"><label for="q">Pesquisar nome<?= $type==='unidade_medida'?' ou sigla':'' ?></label><div class="input-wrap"><input id="q" name="q" maxlength="120" value="<?= $e($q) ?>"></div></div><button class="button secondary" type="submit">Pesquisar</button></form>
<div class="table-wrap" role="region" aria-label="Lista do catálogo" tabindex="0"><table><thead><tr><th>Nome</th><th><?= $type==='categoria'?'Descrição':'Sigla / casas decimais' ?></th><th>Situação</th><th>Ações</th></tr></thead><tbody>
<?php foreach($items as $item): ?><tr><td><?= $e($item['nome']) ?></td><td><?= $type==='categoria'?$e($item['descricao']??'—'):$e($item['sigla']).' / '.(int)$item['casas_decimais'] ?></td><td><span class="badge <?= $item['ativo']?'':'neutral' ?>"><?= $item['ativo']?'Ativa':'Inativa' ?></span></td><td><a class="button secondary" href="<?= $e($basePath.$path) ?>/editar?id=<?= (int)$item['id'] ?>">Editar</a><?php if($type==='categoria'&&$item['ativo']): ?> <a class="button secondary" href="<?= $e($basePath.$path) ?>/inativar?id=<?= (int)$item['id'] ?>">Inativar</a><?php endif; ?></td></tr><?php endforeach; ?>
<?php if(!$items): ?><tr><td colspan="4">Nenhum registro encontrado.</td></tr><?php endif; ?>
</tbody></table></div>
<?php require __DIR__.'/paginacao.php'; ?>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
