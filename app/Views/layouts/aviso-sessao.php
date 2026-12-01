<?php if ($user->expiraEm !== null): ?>
<dialog class="modal" id="aviso-sessao" data-session-warning data-remaining="<?= max(0, $user->expiraEm - time()) ?>" data-login-url="<?= $e($basePath) ?>/login?aviso=sessao" data-renew-url="<?= $e($basePath) ?>/renovar-sessao" data-status-url="<?= $e($basePath) ?>/estado-sessao">
  <div class="modal-body"><h2>Sua sessão está prestes a expirar</h2><p role="status" data-session-message>Salve seu trabalho. Dados ainda não enviados podem ser perdidos ao encerrar a sessão.</p><button class="button primary" type="button" data-session-renew>Continuar sessão</button><form method="dialog"><button class="button secondary">Fechar aviso</button></form></div>
</dialog>
<?php endif; ?>
