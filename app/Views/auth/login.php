<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<div class="auth-layout">
  <aside class="auth-story">
    <div class="brand"><?php require __DIR__ . '/../components/marca.php'; ?><span class="brand-label">COGRAN<small>CONTROLE DE INSUMOS</small></span></div>
    <div class="story-content"><span class="eyebrow">PLANEJAMENTO & CONTROLE</span><h1>Uma base clara.<br>Decisões <span>precisas.</span></h1><p>Insumos, movimentações e produção conectados em uma única visão.</p>
      <div class="story-flow" aria-hidden="true"><span><?= \Cogran\Core\View::icon('box') ?>Insumos</span><i>→</i><span><?= \Cogran\Core\View::icon('arrow') ?>Controle</span><i>→</i><span><?= \Cogran\Core\View::icon('chart') ?>Decisões</span></div>
    </div>
    <div class="story-footer"><span class="small-dot"></span> Controladoria geral</div>
  </aside>
  <main class="auth-main" id="conteudo" tabindex="-1">
    <div class="login-box">
      <div class="login-emblem"><?= \Cogran\Core\View::icon('shield') ?></div>
      <span class="eyebrow text-muted">BEM-VINDO AO COGRAN</span>
      <h2>Acesse sua conta</h2><p class="lead">Entre com seu usuário para continuar.</p>
      <?php $notice = ['senha' => 'Senha alterada. Entre novamente com sua nova senha.', 'saiu' => 'Você saiu do sistema com segurança.', 'sessao' => 'Entre para acessar o sistema. Sua sessão pode ter expirado.'][is_string($_GET['aviso'] ?? null) ? $_GET['aviso'] : ''] ?? null; ?>
      <?php if ($notice): ?><div class="feedback" role="status"><?= $e($notice) ?></div><?php endif; ?>
      <?php if (isset($error)): ?><div class="feedback error" role="alert" id="form-error"><?= $e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= $e($basePath) ?>/login" data-loading-form>
        <input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>">
        <div class="field"><label for="login">Usuário</label><div class="input-wrap"><?= \Cogran\Core\View::icon('user') ?><input id="login" name="login" autocomplete="username" maxlength="60" placeholder="Seu usuário de acesso" value="<?= $e($login ?? '') ?>" required <?= isset($error) ? 'aria-describedby="form-error"' : '' ?>></div></div>
        <div class="field"><label for="senha">Senha</label><div class="input-wrap"><?= \Cogran\Core\View::icon('lock') ?><input id="senha" type="password" name="senha" autocomplete="current-password" maxlength="72" placeholder="Digite sua senha" required><button type="button" class="password-toggle" data-password-toggle="senha" aria-label="Mostrar senha" aria-pressed="false"><?= \Cogran\Core\View::icon('eye') ?></button></div></div>
        <div class="form-support"><?= \Cogran\Core\View::icon('info') ?><span>Problemas com o acesso? Procure o administrador.</span></div>
        <button class="button primary full-width" type="submit"><span data-button-label>Entrar no sistema</span><span class="button-arrow" aria-hidden="true">→</span></button>
      </form>
      <div class="login-security"><?= \Cogran\Core\View::icon('shield') ?><span>Seu acesso é individual. Não compartilhe sua senha.</span></div>
    </div>
    <footer class="auth-footer"><span>COGRAN</span><span>Planejamento e Controle da Produção</span></footer>
  </main>
</div>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
