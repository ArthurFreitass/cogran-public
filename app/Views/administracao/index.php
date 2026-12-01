<?php require dirname(__DIR__).'/layouts/cabecalho.php'; ?>
<div class="m9-shell">
<header class="m9-heading"><div><span class="eyebrow">GOVERNANÇA DO SISTEMA</span><h1>Administração</h1><p>Organize as configurações do sistema com controle de acesso e histórico de alterações.</p></div><span class="m9-seal"><?= \Cogran\Core\View::icon('shield') ?> Acesso administrativo</span></header>
<nav class="m9-shortcuts" aria-label="Áreas administrativas"><a href="<?= $e($basePath) ?>/administracao" aria-current="page"><?= \Cogran\Core\View::icon('settings') ?><span><strong>Parâmetros globais</strong><small>Configuração e vigência</small></span></a><a href="<?= $e($basePath) ?>/usuarios"><?= \Cogran\Core\View::icon('users') ?><span><strong>Usuários e acesso</strong><small>Contas individuais da equipe</small></span></a><a href="<?= $e($basePath) ?>/cargos"><?= \Cogran\Core\View::icon('lock') ?><span><strong>Cargos e permissões</strong><small>Autorizações existentes</small></span></a></nav>
<section class="m9-overview"><div><span class="eyebrow">PARÂMETROS GLOBAIS</span><h2>Configurações por área</h2><p>Valores próprios dos insumos têm prioridade. Alterações preservam os registros anteriores.</p></div><div class="m9-count"><strong><?= count($current) ?></strong><span>de <?= count($catalog) ?> configurados</span></div></section>
<p class="m9-caption">Os valores operacionais devem ser definidos pelo responsável. Na ausência de configuração, as salvaguardas locais existentes permanecem em vigor.</p>
<?php $groups=[];foreach($catalog as $key=>$d)$groups[$d[0]][$key]=$d;foreach($groups as $group=>$definitions): ?>
<section class="m9-group"><h2><?= $e($group) ?></h2><div class="m9-config-grid">
<?php foreach($definitions as $key=>$d):$v=$current[$key]??null;$pending=$key==='inatividade_segundos'&&!$sessionReady; ?>
<article class="m9-config"><div class="m9-config-title"><h3><?= $e($d[1]) ?></h3><span class="m9-badge <?= $v?'is-success':'is-pending' ?>"><?= $pending?'Atualização pendente':($v?'Vigente':'Não configurado') ?></span></div><p><?= $e($d[5]) ?></p><div class="m9-config-bottom"><strong><?= $v?$e(str_replace('.',',',$v['valor'])):'—' ?> <small><?= $e($d[2]) ?></small></strong><a class="button secondary" href="<?= $e($basePath.'/administracao/parametro?chave='.rawurlencode($key)) ?>"><?= $pending?'Ver condição':($v?'Ver e alterar':'Configurar') ?> <?= \Cogran\Core\View::icon('chevron-right') ?></a></div></article>
<?php endforeach; ?></div></section><?php endforeach; ?>
</div>
<?php require dirname(__DIR__).'/layouts/rodape.php'; ?>
