<?php
require __DIR__.'/../layouts/cabecalho.php';
$linked=in_array($kind,['DEVOLUCAO','ESTORNO'],true);
$ready=$state&&($kind!=='PERDA'||($catalog['type']&&$catalog['reasons']));
$presentation=[
    'PERDA'=>['icon'=>'loss','description'=>'Registre material inutilizado ou descartado, com causa e justificativa.','legend'=>'Dados da perda','button'=>'Confirmar perda'],
    'DEVOLUCAO'=>['icon'=>'return','description'=>'Registre o retorno ao estoque vinculado à movimentação de origem.','legend'=>'Dados da devolução','button'=>'Confirmar devolução'],
    'CONSUMO'=>['icon'=>'consume','description'=>'Informe o uso de material com quantidade e justificativa.','legend'=>'Dados do consumo manual','button'=>'Confirmar consumo manual'],
    'ESTORNO'=>['icon'=>'undo','description'=>'Confira a origem e justifique a compensação integral do lançamento.','legend'=>'Dados do estorno','button'=>'Confirmar estorno'],
][$kind];
?>
<div class="page-heading m3-heading">
  <div class="m3-heading-body"><span class="m3-heading-icon"><?= \Cogran\Core\View::icon($presentation['icon']) ?></span><div><h1><?= $e($title) ?></h1><p><?= $e($presentation['description']) ?></p></div></div>
</div>
<section class="card user-form-card m2-form m3-card">
  <div class="card-heading"><h2><?= $linked?'Localize a movimentação':'Selecione o insumo' ?></h2><p><?= $linked?'Informe o ID da origem para consultar seus dados antes de continuar.':'Carregue o insumo para conferir a unidade e o saldo atual.' ?></p></div>
  <?php if($kind==='CONSUMO'): ?>
  <div class="feedback m3-notice" role="status"><?= \Cogran\Core\View::icon('info') ?><div><strong>Registro manual de consumo</strong><p>Consumo manual com justificativa. A geração automática por produção será integrada ao módulo de consumo.</p></div></div>
  <?php endif; ?>
  <?php if($kind==='PERDA'&&(!$catalog['type']||!$catalog['reasons'])): ?>
  <div class="feedback m3-notice warning" role="status" id="m3-catalogo-aviso"><?= \Cogran\Core\View::icon('loss') ?><div><strong>Cadastro de causas pendente</strong><p>Não há causas ativas de PERDA. Solicite configuração autorizada.</p></div></div>
  <?php endif; ?>
  <?php if(isset($error)): ?>
  <div class="feedback error m3-notice" role="alert" id="m3-form-error"><?= \Cogran\Core\View::icon('info') ?><div><strong>Confira os dados informados</strong><p><?= $e($error) ?></p></div></div>
  <?php endif; ?>
  <form method="get" action="<?= $e($basePath.$path) ?>" class="entry-selector m3-selector">
    <div class="field">
      <?php if($linked): ?>
      <label for="origem_id">Movimentação de origem (ID) *</label>
      <input id="origem_id" name="origem_id" required inputmode="numeric" value="<?= $e((string)($source['id']??'')) ?>" aria-describedby="m3-origem-ajuda">
      <small id="m3-origem-ajuda">Use o ID exibido no histórico ou no comprovante da movimentação.</small>
      <?php else: ?>
      <label for="selecao-insumo">Insumo *</label>
      <select name="insumo_id" id="selecao-insumo" required><option value="">Selecione</option><?php foreach($items as $i): ?><option value="<?= (int)$i['id'] ?>" <?= $state&&(int)$state['item']['id']===(int)$i['id']?'selected':'' ?>><?= $e($i['codigo'].' — '.$i['nome']) ?></option><?php endforeach; ?></select>
      <?php endif; ?>
    </div>
    <button class="button secondary" type="submit"><?= \Cogran\Core\View::icon('search') ?>Carregar dados</button>
  </form>
  <?php if(!$state&&$values): ?>
  <fieldset class="m2-fields m3-saved"><legend>Dados digitados</legend><p>Confira os valores abaixo antes de carregar os dados novamente.</p>
    <dl class="stock-data"><?php foreach($values as $field=>$value): ?><?php if($value!==''): ?><div><dt><?= $e(['quantidade'=>'Quantidade','ocorrencia'=>'Ocorrência informada','documento'=>'Referência','justificativa'=>'Justificativa','motivo_movimentacao_id'=>'Causa (ID)','justificativa_duplicidade'=>'Justificativa de semelhança'][$field]??$field) ?></dt><dd><?= $e($value) ?></dd></div><?php endif; ?><?php endforeach; ?></dl>
  </fieldset>
  <?php endif; ?>
  <?php if($state): ?>
  <div class="m3-summary" aria-labelledby="m3-insumo-titulo">
    <div><span class="eyebrow">Insumo selecionado</span><h3 id="m3-insumo-titulo"><?= $e($state['item']['codigo'].' — '.$state['item']['nome']) ?></h3></div>
    <dl class="stock-data">
      <div><dt>Saldo atual</dt><dd class="m3-value"><?= $e($state['saldo'].' '.$state['unit']['sigla']) ?></dd></div>
      <div><dt>Unidade</dt><dd><?= $e($state['unit']['sigla']) ?> · <?= (int)$state['unit']['casas_decimais'] ?> casas decimais</dd></div>
      <?php if($source): ?>
      <div><dt>Movimentação de origem</dt><dd>#<?= (int)$source['id'] ?> · <?= $e($source['tipo']) ?></dd></div>
      <div><dt>Quantidade original</dt><dd><?= $e($source['quantidade'].' '.$state['unit']['sigla']) ?></dd></div>
      <?php if($kind==='DEVOLUCAO'): ?><div><dt>Saldo devolvível</dt><dd class="m3-value"><?= $e($source['remaining'].' '.$state['unit']['sigla']) ?></dd></div><?php endif; ?>
      <?php endif; ?>
    </dl>
  </div>
  <form method="post" action="<?= $e($basePath.$path) ?>" data-loading-form <?= isset($error)?'aria-describedby="m3-form-error"':'' ?>>
    <input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>">
    <input type="hidden" name="_versao" value="<?= $e($version) ?>">
    <input type="hidden" name="insumo_id" value="<?= (int)$state['item']['id'] ?>">
    <?php if($linked): ?><input type="hidden" name="origem_id" value="<?= (int)$source['id'] ?>"><?php endif; ?>
    <fieldset class="m2-fields m3-fields"><legend><?= $e($presentation['legend']) ?></legend>
      <p class="form-hint">Campos com * são obrigatórios.</p>
      <?php if($kind==='ESTORNO'): ?><div class="feedback m3-notice"><?= \Cogran\Core\View::icon('undo') ?><p>O estorno compensa integralmente a quantidade da origem. O lançamento original permanece no histórico.</p></div><?php endif; ?>
      <div class="user-form-grid">
        <?php if($kind!=='ESTORNO'): ?>
        <div class="field"><label for="quantidade">Quantidade *</label><input id="quantidade" name="quantidade" required inputmode="decimal" value="<?= $e($values['quantidade']??'') ?>" aria-describedby="m3-precisao-ajuda"><small id="m3-precisao-ajuda">Até <?= (int)$state['unit']['casas_decimais'] ?> casas, sem arredondamento.</small></div>
        <?php endif; ?>
        <?php if($kind==='PERDA'): ?>
        <div class="field"><label for="motivo_movimentacao_id">Causa da perda *</label><select id="motivo_movimentacao_id" name="motivo_movimentacao_id" required><option value="">Selecione</option><?php foreach($catalog['reasons'] as $r): ?><option value="<?= (int)$r['id'] ?>" <?= (string)($values['motivo_movimentacao_id']??'')===(string)$r['id']?'selected':'' ?>><?= $e($r['nome']) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="field"><label for="ocorrencia">Ocorrência (Brasília) *</label><input type="datetime-local" name="ocorrencia" id="ocorrencia" required value="<?= $e($values['ocorrencia']??$localNow) ?>" aria-describedby="m3-data-ajuda"><small id="m3-data-ajuda">Somente dia atual; datas futuras e períodos fechados são rejeitados.</small></div>
        <div class="field"><label for="documento">Referência (opcional)</label><input name="documento" id="documento" maxlength="60" value="<?= $e($values['documento']??'') ?>"></div>
        <div class="field m3-field-wide"><label for="justificativa">Justificativa *</label><textarea name="justificativa" id="justificativa" maxlength="500" rows="4" required><?= $e($values['justificativa']??'') ?></textarea></div>
      </div>
    </fieldset>
    <?php if(isset($duplicate)): ?>
    <div class="m3-duplicate">
      <div class="feedback warning m3-notice" role="alert" id="m3-duplicidade-aviso"><?= \Cogran\Core\View::icon('loss') ?><p><?= $e($warning) ?></p></div>
      <input type="hidden" name="_duplicidade" value="<?= $e($duplicate['token']) ?>"><input type="hidden" name="_expira_duplicidade" value="<?= $e($duplicate['expires']) ?>">
      <div class="field"><label for="justificativa_duplicidade">Justificativa da nova operação semelhante *</label><textarea id="justificativa_duplicidade" name="justificativa_duplicidade" maxlength="500" rows="3" required><?= $e($values['justificativa_duplicidade']??'') ?></textarea></div>
      <div class="m3-confirmation"><label for="confirmar_semelhante"><input id="confirmar_semelhante" type="checkbox" name="confirmar_semelhante" value="1" required aria-describedby="m3-duplicidade-aviso"><span>Confirmo uma nova operação intencional semelhante.</span></label></div>
    </div>
    <?php endif; ?>
    <div class="m3-confirmation field"><label for="confirmar"><input id="confirmar" name="confirmar" type="checkbox" value="1" required><span>Revisei os dados e confirmo a movimentação imutável.</span></label></div>
    <div class="m3-actions">
      <button type="submit" class="button <?= $kind==='ESTORNO'?'sensitive':'primary' ?>" <?= $ready?'':'disabled' ?> <?= !$ready&&$kind==='PERDA'?'aria-describedby="m3-catalogo-aviso"':'' ?>><?= \Cogran\Core\View::icon($presentation['icon']) ?><span data-button-label><?= $e($presentation['button']) ?></span></button>
      <?php if(\Cogran\Services\AutorizacaoService::allows($permissions??[],'consultar_historico_movimentacoes','PROPRIAS')): ?><a class="button secondary" href="<?= $e($basePath) ?>/movimentacoes/historico">Voltar ao histórico</a><?php endif; ?>
    </div>
  </form>
  <?php endif; ?>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
