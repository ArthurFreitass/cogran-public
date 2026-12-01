<?php require __DIR__.'/../layouts/cabecalho.php';$off=$mode==='deactivate';$label=$off?'Inativar':($mode==='edit'?'Editar':'Cadastrar'); ?>
<p class="breadcrumb"><a href="<?= $e($basePath.$path) ?>"><?= $e($title) ?></a> <span>/</span> <?= $label ?></p>
<div class="page-heading"><div><h1><?= $label ?> <?= $type==='categoria'?'categoria':'unidade de medida' ?></h1><p>Preencha os dados e confirme a operação.</p></div><a class="button secondary" href="<?= $e($basePath.$path) ?>">Voltar à listagem</a></div>
<section class="card user-form-card m2-form"><div class="card-heading"><h2><?= $off?$e($values['nome']):'Dados do catálogo' ?></h2><p><?= $type==='categoria'?'Sem carga oficial pré-definida. Categorias com insumos ativos exigem reclassificação antes da inativação.':'Precisão entre 0 e 4 casas. Conversões não estão disponíveis. A sigla vinculada é preservada; movimentações impedem reduzir a precisão.' ?></p></div>
<?php if(isset($error)): ?><div class="feedback error" id="m2-erro" role="alert"><?= $e($error) ?></div><?php endif; ?>
<form method="post" action="<?= $e($basePath.$path.'/'.($off?'inativar':($mode==='edit'?'editar':'novo')).($targetId?'?id='.(int)$targetId:'')) ?>" data-loading-form <?= $off?'data-m2-confirm':'' ?>>
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>"><input type="hidden" name="_versao" value="<?= $e($version) ?>">
<?php if(!$off): ?>
<div class="field"><label for="nome">Nome *</label><div class="input-wrap"><input id="nome" name="nome" required maxlength="<?= $type==='categoria'?80:60 ?>" value="<?= $e($values['nome']??'') ?>" <?= isset($error)?'aria-describedby="m2-erro"':'' ?>></div></div>
<?php if($type==='categoria'): ?><div class="field"><label for="descricao">Descrição</label><textarea id="descricao" name="descricao" maxlength="255" rows="3"><?= $e($values['descricao']??'') ?></textarea></div>
<?php else: ?><div class="user-form-grid"><div class="field"><label for="sigla">Sigla *</label><div class="input-wrap"><input id="sigla" name="sigla" maxlength="10" required value="<?= $e($values['sigla']??'') ?>"></div></div><div class="field"><label for="casas_decimais">Casas decimais *</label><select id="casas_decimais" name="casas_decimais" required><?php for($n=0;$n<=4;$n++): ?><option value="<?= $n ?>" <?= (string)($values['casas_decimais']??'0')===(string)$n?'selected':'' ?>><?= $n ?></option><?php endfor; ?></select></div></div><?php endif; ?>
<?php endif; ?>
<div class="field"><label for="confirmar"><input id="confirmar" type="checkbox" name="confirmar" value="1" required> Confirmo <?= $off?'a inativação':'os dados do cadastro' ?>.</label></div>
<button class="button primary" type="submit"><span data-button-label><?= $label ?></span></button>
</form>
<?php if($off): ?><dialog class="role-confirm" data-m2-dialog aria-labelledby="m2-dialog-title"><h2 id="m2-dialog-title">Inativar categoria?</h2><p>Ela deixará de estar disponível em novos cadastros de insumos.</p><button type="button" class="button secondary" data-m2-cancel>Voltar</button> <button type="button" class="button primary" data-m2-accept>Inativar</button></dialog><?php endif; ?>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
