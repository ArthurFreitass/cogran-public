<?php
use Cogran\Core\View;
use Cogran\Middleware\CsrfMiddleware;
$basePath = $basePath ?? '/cogran/public';
$e = [View::class, 'escape'];
$title = $title ?? 'Acesse sua conta';
$cssVersion = (string) filemtime(dirname(__DIR__, 3) . '/public/assets/css/app.css');
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title><?= $e($title) ?> · COGRAN<?= \Cogran\Core\LocalDemo::enabled() ? ' · Demonstração' : '' ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= $e($basePath) ?>/assets/img/project-mark.svg">
  <link rel="stylesheet" href="<?= $e($basePath) ?>/assets/css/app.css?v=<?= $e($cssVersion) ?>">
  <?php if(!empty($m7Page)): ?><link rel="stylesheet" href="<?= $e($basePath) ?>/assets/css/m7.css?v=<?= (int)filemtime(dirname(__DIR__,3).'/public/assets/css/m7.css') ?>"><script type="module" src="<?= $e($basePath) ?>/assets/js/m7.js?v=<?= (int)filemtime(dirname(__DIR__,3).'/public/assets/js/m7.js') ?>"></script><?php endif; ?>
  <script type="module" src="<?= $e($basePath) ?>/assets/js/app.js"></script>
  <?php if(!empty($m9Page)): ?><link rel="stylesheet" href="<?= $e($basePath) ?>/assets/css/m9.css?v=<?= (int)filemtime(dirname(__DIR__,3).'/public/assets/css/m9.css') ?>"><?php endif; ?>
  <?php if(!empty($m8Page)): ?><link rel="stylesheet" href="<?= $e($basePath) ?>/assets/css/m8.css?v=<?= (int)filemtime(dirname(__DIR__,3).'/public/assets/css/m8.css') ?>"><script type="module" src="<?= $e($basePath) ?>/assets/js/m8.js?v=<?= (int)filemtime(dirname(__DIR__,3).'/public/assets/js/m8.js') ?>"></script><?php endif; ?>
</head>
<body class="<?= isset($user) ? 'admin-page' : 'auth-page' ?>">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<?php if (isset($user)): ?>
<?php
// O menu possui laços próprios: não deixar suas variáveis sobrescrever a view.
(static function(string $basePath,string $title,array $permissions,?string $m2Section,callable $e,string $activeRole):void{
    require __DIR__ . '/menu.php';
})($basePath,$title,$permissions??[],$m2Section??null,$e,$user->cargo);
?>
<button class="nav-overlay" data-sidebar-close aria-label="Fechar navegação" tabindex="-1"></button>
<div class="workspace">
  <header class="topbar">
    <div class="topbar-start"><button class="icon-button" data-sidebar-toggle aria-label="Alternar navegação" aria-controls="sidebar" aria-expanded="true"><?= View::icon('menu') ?></button><span class="topbar-title">Planejamento e Controle da Produção</span></div>
    <details class="user-menu">
      <summary><span class="avatar"><?= $e(mb_substr($user->nome, 0, 1)) ?></span><span class="user-label"><strong><?= $e($user->nome) ?></strong><small><?= $e($user->cargo) ?></small></span><span class="dropdown-arrow">⌄</span></summary>
      <div class="dropdown"><a href="<?= $e($basePath) ?>/alterar-senha"><?= View::icon('lock') ?>Alterar senha</a><form method="post" action="<?= $e($basePath) ?>/logout"><input type="hidden" name="_csrf" value="<?= $e(CsrfMiddleware::token()) ?>"><button type="submit"><?= View::icon('exit') ?>Sair do sistema</button></form></div>
    </details>
  </header>
  <main id="conteudo" class="main-content" tabindex="-1">
<?php endif; ?>
