<?php require __DIR__.'/../layouts/cabecalho.php';
$labels=['novo'=>'Criar cargo','editar'=>'Editar cargo','clonar'=>'Clonar cargo','inativar'=>'Inativar cargo'];
$url=$basePath.'/cargos/'.($mode==='novo'?'novo':$mode).($targetId!==null?'?id='.(int)$targetId:''); ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/cargos">Cargos</a> <span>/</span> <?= $e($labels[$mode]) ?></p>
<div class="page-heading"><div><h1><?= $e($labels[$mode]) ?></h1><p>Revise a configuração antes de confirmar.</p></div><a class="button secondary" href="<?= $e($basePath) ?>/cargos">Voltar à listagem</a></div>
<section class="card user-form-card role-form-card">
<?php if(isset($error)): ?><div class="feedback error" id="cargo-erro" role="alert"><?= $e($error) ?></div><?php endif; ?>
<?php if(!empty($conflict)): ?><a class="button primary" href="<?= $e($url) ?>">Reabrir com os dados atuais</a>
<?php else: ?>
<div class="card-heading"><h2><?= $mode==='inativar'?$e($values['nome']):'Identificação e acessos' ?></h2><p><?= $mode==='clonar'?'A origem e os usuários vinculados serão preservados.':'As permissões passam a valer na próxima requisição.' ?></p></div>
<form method="post" action="<?= $e($url) ?>" data-loading-form data-role-form <?= $mode==='inativar'?'data-role-confirm="role-confirm"':'' ?>>
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>"><input type="hidden" name="_versao" value="<?= $e($version) ?>">
<?php if($mode==='inativar'): ?><p>Este cargo será inativado. Usuários e histórico não serão excluídos ou reatribuídos.</p>
<?php else: ?>
<?php foreach(['nome'=>['Nome',60],'descricao'=>['Descrição',255]] as $key=>[$label,$max]): ?><div class="field"><label for="<?= $key ?>"><?= $e($label) ?></label><div class="input-wrap"><input id="<?= $key ?>" name="<?= $key ?>" value="<?= $e($values[$key]??'') ?>" maxlength="<?= $max ?>" <?= $key==='nome'?'required':'' ?> <?= isset($error)?'aria-describedby="cargo-erro"':'' ?>></div></div><?php endforeach; ?>
<div class="field"><label for="ativo">Estado</label><select id="ativo" name="ativo" required <?= isset($error)?'aria-describedby="cargo-erro"':'' ?>><option value="1" <?= $values['ativo']?'selected':'' ?>>Ativo</option><option value="0" <?= !$values['ativo']?'selected':'' ?>>Inativo</option></select></div>
<p class="form-hint">Selecione somente os acessos necessários. Escopos restritos limitam a permissão. Solicitar e aprovar ajustes no mesmo cargo exige atenção à segregação por operação (RN025).</p>
<div class="feedback" role="status" data-role-risk <?= empty($warning)?'hidden':'' ?>>Aviso RN025: este cargo pode solicitar e aprovar ajustes. O aprovador não pode aprovar a própria solicitação.</div>
<?php
$groups=[];
foreach($catalog as $p){
 $code=$p['codigo'];
 if(in_array($code,['gerenciar_usuarios','gerenciar_cargos_permissoes','visualizar_dashboard'],true))$group='Acesso e administração';
 elseif(strpos($code,'ajuste')!==false||strpos($code,'inventario')!==false||$code==='consultar_divergencias')$group='Inventário e ajustes';
 elseif(strpos($code,'producao')!==false||strpos($code,'consumo')!==false)$group='Produção e consumo';
 elseif(strpos($code,'registrar_')===0||strpos($code,'movimentac')!==false)$group='Movimentações';
 elseif(strpos($code,'insumos')!==false||in_array($code,['gerenciar_categorias_unidades','configurar_reposicao'],true))$group='Cadastro de insumos';
 else $group='Consultas e dados';
 $groups[$group][]=$p;
}
foreach($groups as $group=>$rows): ?>
<fieldset class="role-permissions"><legend><?= $e($group) ?></legend>
<?php foreach($rows as $p): $selected=array_key_exists($p['codigo'],$values['permissoes'])?($values['permissoes'][$p['codigo']]??'IRRESTRITO'):'NEGADA'; ?>
<div class="field"><label for="perm-<?= (int)$p['id'] ?>"><?= $e($p['descricao']) ?></label><select id="perm-<?= (int)$p['id'] ?>" name="permissoes[<?= (int)$p['id'] ?>]" data-permission="<?= $e($p['codigo']) ?>" <?= isset($error)?'aria-describedby="cargo-erro"':'' ?>><option value="NEGADA" <?= $selected==='NEGADA'?'selected':'' ?>>Sem permissão</option><?php foreach($p['escopos'] as $scope): ?><option value="<?= $e($scope) ?>" <?= $selected===$scope?'selected':'' ?>><?= $e(['IRRESTRITO'=>'Irrestrito','CONSUMO'=>'Consumo/produção','REDUZIDO'=>'Reduzido','PROPRIAS'=>'Próprias movimentações','PARAMETROS'=>'Parâmetros'][$scope]) ?></option><?php endforeach; ?></select></div>
<?php endforeach; ?></fieldset><?php endforeach; ?>
<?php endif; ?>
<div class="field"><label for="confirmar"><input id="confirmar" type="checkbox" name="confirmar" value="1" required> Confirmo esta alteração de configuração.</label></div>
<button class="button primary" type="submit"><span data-button-label><?= $e($labels[$mode]) ?></span></button>
</form>
<?php if($mode==='inativar'): ?>
<dialog id="role-confirm" class="role-confirm" aria-labelledby="role-confirm-title"><h2 id="role-confirm-title">Confirmar inativação</h2><p>O cargo ficará inativo. Os vínculos e o histórico serão preservados.</p><div class="filter-actions"><button type="button" class="button secondary" data-role-cancel>Voltar</button><button type="button" class="button primary" data-role-proceed>Inativar cargo</button></div></dialog>
<?php endif; endif; ?>
</section>
<?php require __DIR__.'/../layouts/rodape.php'; ?>
