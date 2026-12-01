<?php require __DIR__.'/../layouts/cabecalho.php'; ?>
<div class="page-heading m3-heading"><div class="m3-heading-body"><span class="m3-heading-icon"><?= \Cogran\Core\View::icon('entry') ?></span><div><h1>Registrar entrada</h1><p>Recebimento de material com documento, operador e histórico preservados.</p></div></div></div>
<section class="card user-form-card m2-form m3-card">
<div class="card-heading"><h2>Selecione o insumo</h2><p>Somente insumos e unidades ativos. A entrada inicial do cadastro não deve ser repetida.</p></div>
<?php if(isset($error)): ?><div class="feedback error" role="alert" id="entrada-erro"><?= $e($error) ?></div><?php endif; ?>
<form method="get" action="<?= $e($basePath) ?>/movimentacoes/entrada" class="entry-selector m3-selector">
<div class="field"><label for="selecao-insumo">Insumo *</label><select name="insumo_id" id="selecao-insumo" required><option value="">Selecione</option><?php foreach($items as $option): ?><option value="<?= (int)$option['id'] ?>" <?= $selected&&(int)$selected['item']['id']===(int)$option['id']?'selected':'' ?>><?= $e($option['codigo'].' — '.$option['nome'].' ('.$option['sigla'].')') ?></option><?php endforeach; ?></select></div>
<button class="button secondary" type="submit">Carregar insumo</button></form>
<?php if(!$items): ?><div class="feedback" role="status">Nenhum insumo ativo disponível para entrada.</div><?php endif; ?>
<?php if(!$selected&&$values): ?><fieldset class="m2-fields"><legend>Dados digitados</legend><p>Nenhuma entrada foi registrada. Confira os dados antes de carregar novamente um insumo ativo.</p><dl class="stock-data"><?php foreach(['quantidade'=>'Quantidade','ocorrencia'=>'Ocorrência informada','documento'=>'Documento','fornecedor'=>'Fornecedor','custo_unitario'=>'Custo informado'] as $field=>$label): ?><?php if(isset($values[$field])&&$values[$field]!==''): ?><div><dt><?= $e($label) ?></dt><dd><?= $e($values[$field]) ?></dd></div><?php endif; ?><?php endforeach; ?></dl></fieldset><?php endif; ?>
<?php if($selected): ?>
<form method="post" action="<?= $e($basePath) ?>/movimentacoes/entrada" data-loading-form>
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>"><input type="hidden" name="_versao" value="<?= $e($version) ?>"><input type="hidden" name="insumo_id" value="<?= (int)$selected['item']['id'] ?>">
<fieldset class="m2-fields"><legend>Recebimento</legend>
<div class="user-form-grid"><div class="field"><label for="unidade-entrada">Unidade</label><div class="input-wrap"><input id="unidade-entrada" value="<?= $e($selected['unit']['sigla'].' — '.$selected['unit']['casas_decimais'].' casas decimais') ?>" readonly></div></div><div class="field"><label for="saldo-entrada">Saldo atual (somente leitura)</label><div class="input-wrap"><input id="saldo-entrada" value="<?= $e($selected['saldo']) ?>" readonly></div></div>
<div class="field"><label for="quantidade">Quantidade *</label><div class="input-wrap"><input id="quantidade" name="quantidade" inputmode="decimal" maxlength="80" required value="<?= $e($values['quantidade']??'') ?>" aria-describedby="precisao-entrada<?= isset($error)?' entrada-erro':'' ?>"></div><small id="precisao-entrada">Positiva, até <?= (int)$selected['unit']['casas_decimais'] ?> casas; não será arredondada.</small></div>
<div class="field"><label for="ocorrencia">Data/hora de ocorrência *</label><div class="input-wrap"><input id="ocorrencia" name="ocorrencia" type="datetime-local" required value="<?= $e($values['ocorrencia']??$localNow) ?>"></div><small>Horário de Brasília. Datas futuras são rejeitadas.</small></div>
<div class="field"><label for="documento">Documento de referência *</label><div class="input-wrap"><input id="documento" name="documento" maxlength="60" required value="<?= $e($values['documento']??'') ?>"></div><small>Mesmo insumo/documento confirmado não pode ser repetido.</small></div>
<div class="field"><label for="fornecedor">Fornecedor (opcional)</label><div class="input-wrap"><input id="fornecedor" name="fornecedor" maxlength="120" value="<?= $e($values['fornecedor']??'') ?>"></div></div>
<?php if($money): ?><div class="field"><label for="custo_unitario">Custo unitário desta entrada (opcional)</label><div class="input-wrap"><input id="custo_unitario" name="custo_unitario" inputmode="decimal" maxlength="80" value="<?= $e($values['custo_unitario']??'') ?>"></div><small>Informativo do recebimento; não altera o custo cadastral vigente nem reavalia movimentos anteriores.</small></div><?php endif; ?>
</div>
<p class="form-hint"><?= $movementPolicy['retroatividade_dias']===0?'Somente ocorrências do dia atual.':'Limite atual: '.(int)$movementPolicy['retroatividade_dias'].' dia(s) anteriores ao dia local.' ?> Períodos fechados não aceitam lançamento. Exceções dependem de política autorizada.</p>
<div class="field m3-confirmation"><label for="confirmar"><input type="checkbox" id="confirmar" name="confirmar" value="1" required><span>Confirmo o recebimento e os dados informados. A entrada confirmada não poderá ser editada ou excluída.</span></label></div>
<div class="m3-actions"><button class="button primary" type="submit"><?= \Cogran\Core\View::icon('entry') ?><span data-button-label>Registrar entrada</span></button></div>
</fieldset></form><?php endif; ?>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
