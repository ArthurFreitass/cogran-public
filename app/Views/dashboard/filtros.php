<form class="m7-filters" method="get" aria-label="Filtros da análise">
<div class="field"><label for="m7-inicio">De</label><input id="m7-inicio" type="date" name="data_inicio" value="<?= $e($filters['data_inicio']) ?>" required></div>
<div class="field"><label for="m7-fim">Até</label><input id="m7-fim" type="date" name="data_fim" value="<?= $e($filters['data_fim']) ?>" required></div>
<div class="field"><label for="m7-categoria">Categoria</label><select id="m7-categoria" name="categoria_id"><option value="">Todas as categorias</option><?php foreach($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $filters['categoria_id']==$c['id']?'selected':'' ?>><?= $e($c['nome']) ?></option><?php endforeach; ?></select></div>
<div class="field"><label for="m7-insumo">Insumo</label><select id="m7-insumo" name="insumo_id"><option value="">Todos os insumos</option><?php foreach($items as $i): ?><option value="<?= (int)$i['id'] ?>" <?= $filters['insumo_id']==$i['id']?'selected':'' ?>><?= $e($i['codigo'].' · '.$i['nome']) ?></option><?php endforeach; ?></select></div>
<?php if($mode==='cronograma'): ?><div class="field"><label for="m7-horizonte">Horizonte (dias)</label><input id="m7-horizonte" name="horizonte" type="number" min="1" max="366" value="<?= (int)$filters['horizonte'] ?>" required></div><?php endif; ?>
<button class="button primary" type="submit"><?= \Cogran\Core\View::icon('stock-search') ?>Atualizar</button><a class="m7-reset" href="<?= $e($basePath.'/'.$mode) ?>">Limpar filtros</a>
</form>
