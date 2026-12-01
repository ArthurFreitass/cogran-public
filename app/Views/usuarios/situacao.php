<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<p class="breadcrumb"><a href="<?= $e($basePath) ?>/usuarios">Usuários</a> <span>/</span> Situação</p>
<div class="page-heading"><div><h1>Situação do usuário</h1><p>Confirme a alteração de acesso da conta.</p></div><a class="button secondary" href="<?= $e($basePath) ?>/usuarios">Voltar à listagem</a></div>
<section class="card user-form-card">
<?php if(isset($error)): ?><div class="feedback error" id="situacao-erro" role="alert"><?= $e($error) ?></div><?php endif; ?>
<?php if(!empty($conflict)): ?>
<a class="button primary" href="<?= $e($basePath) ?>/usuarios/situacao?id=<?= (int)$targetId ?>">Reabrir com os dados atuais</a>
<?php else: $deactivate=(int)$target['ativo']===1; ?>
<div class="card-heading"><h2><?= $e($target['nome']) ?></h2><p><?= $e($target['cargo_nome']) ?> · <span class="badge <?= $deactivate?'':'neutral' ?>"><?= $deactivate?'Ativa':'Inativa' ?></span></p></div>
<?php if($pendingAdjustments>0): ?><div class="feedback" role="status">Esta conta possui <?= (int)$pendingAdjustments ?> solicitação(ões) de ajuste pendente(s). Elas continuarão visíveis e não serão alteradas por esta ação.</div><?php endif; ?>
<p><?= $deactivate?'A desativação impedirá novos logins e encerrará as sessões abertas desta conta.':'A reativação permitirá novo login conforme a política vigente. As sessões encerradas continuarão encerradas.' ?></p>
<form method="post" action="<?= $e($basePath) ?>/usuarios/situacao?id=<?= (int)$target['id'] ?>" data-loading-form>
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>">
<input type="hidden" name="_versao" value="<?= $e($version) ?>">
<input type="hidden" name="acao" value="<?= $deactivate?'desativar':'reativar' ?>">
<?php if($deactivate): ?><div class="field"><label for="motivo">Motivo da desativação</label><div class="input-wrap"><input id="motivo" name="motivo" maxlength="255" required value="<?= $e($reason??'') ?>" <?= isset($error)?'aria-describedby="situacao-erro"':'' ?>></div></div><?php endif; ?>
<div class="field"><label for="confirmar"><input id="confirmar" type="checkbox" name="confirmar" value="1" required <?= isset($error)?'aria-describedby="situacao-erro"':'' ?>> Confirmo que desejo <?= $deactivate?'desativar':'reativar' ?> esta conta.</label></div>
<button class="button primary" type="submit"><span data-button-label><?= $deactivate?'Desativar usuário':'Reativar usuário' ?></span></button>
</form>
<?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
