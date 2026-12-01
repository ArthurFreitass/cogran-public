<?php require __DIR__ . '/../layouts/cabecalho.php'; ?>
<p class="breadcrumb">Administração <span>/</span> Usuários</p>
<div class="page-heading"><div><h1>Usuários</h1><p>Consulte as contas e seus cargos de acesso.</p></div><a class="button primary" href="<?= $e($basePath) ?>/usuarios/novo"><?= \Cogran\Core\View::icon('users') ?>Cadastrar usuário</a></div>
<?php $editNotice=$_SESSION['usuario_editado']??null; unset($_SESSION['usuario_editado']); if(is_string($editNotice)): ?><div class="feedback" role="status"><?= $e($editNotice) ?></div><?php endif; ?>
<section class="card users-card" aria-label="Contas cadastradas">
  <div class="users-card-heading"><div><h2>Contas cadastradas</h2><p>Pesquise e filtre os acessos ao sistema.</p></div><span class="badge neutral"><?= (int)$total ?> resultado(s)</span></div>
  <form class="user-filters" method="get" action="<?= $e($basePath) ?>/usuarios">
    <div class="field"><label for="q">Nome ou usuário</label><div class="input-wrap"><?= \Cogran\Core\View::icon('user') ?><input id="q" name="q" maxlength="120" value="<?= $e($filters['q']) ?>" placeholder="Pesquisar contas"></div></div>
    <div class="field"><label for="cargo-filtro">Cargo</label><select id="cargo-filtro" name="cargo_id"><option value="">Todos os cargos</option><?php foreach($roles as $role): ?><option value="<?= (int)$role['id'] ?>" <?= $filters['cargo_id']===(int)$role['id']?'selected':'' ?>><?= $e($role['nome']) ?><?= $role['ativo']?'':' (inativo)' ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="ativo-filtro">Situação</label><select id="ativo-filtro" name="ativo"><option value="">Todas</option><option value="1" <?= $filters['ativo']==='1'?'selected':'' ?>>Ativas</option><option value="0" <?= $filters['ativo']==='0'?'selected':'' ?>>Inativas</option></select></div>
    <div class="filter-actions"><button class="button primary" type="submit">Filtrar</button><a class="button secondary" href="<?= $e($basePath) ?>/usuarios">Limpar</a></div>
  </form>
  <p class="users-table-hint" id="users-table-help">Deslize a tabela para consultar todas as colunas.</p>
  <div class="table-scroll" role="region" aria-label="Resultados da pesquisa de usuários" aria-describedby="users-table-help" tabindex="0"><table><caption class="sr-only">Usuários encontrados e situação de suas contas</caption><thead><tr><th scope="col">Nome</th><th scope="col">Usuário</th><th scope="col">Cargo</th><th scope="col">Situação</th><th scope="col">Primeiro acesso</th><th scope="col">Ações</th></tr></thead><tbody>
  <?php foreach($items as $item): ?><tr><td><?= $e($item['nome']) ?></td><td><?= $e($item['login']) ?></td><td><?= $e($item['cargo_nome']) ?><?= $item['cargo_ativo']?'':' (inativo)' ?></td><td><span class="badge <?= $item['ativo']?'':'neutral' ?>"><?= $item['ativo']?'Ativa':'Inativa' ?></span></td><td><?= $item['troca_senha_obrigatoria']?'Troca de senha pendente':'Senha definida' ?></td><td><a class="button secondary" href="<?= $e($basePath) ?>/usuarios/editar?id=<?= (int)$item['id'] ?>" aria-label="Editar <?= $e($item['nome']) ?>">Editar</a><?php if(!empty($canReset[$item['id']])): ?> <a class="button secondary" href="<?= $e($basePath) ?>/usuarios/redefinir-senha?id=<?= (int)$item['id'] ?>">Redefinir senha</a><?php endif; ?><?php if(!empty($canState[$item['id']])): ?> <a class="button secondary" href="<?= $e($basePath) ?>/usuarios/situacao?id=<?= (int)$item['id'] ?>"><?= $item['ativo']?'Desativar':'Reativar' ?></a><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if(!$items): ?><tr><td colspan="6"><div class="empty-state"><h2>Nenhum usuário encontrado</h2><p>Revise a pesquisa ou os filtros selecionados.</p></div></td></tr><?php endif; ?>
  </tbody></table></div>
  <nav class="user-pagination" aria-label="Paginação de usuários"><span><?= (int)$total ?> resultado(s) · Página <?= (int)$page ?> de <?= (int)$pages ?></span><div>
    <?php foreach(['Anterior'=>$page-1,'Próxima'=>$page+1] as $label=>$target): ?><?php if($target>=1 && $target<=$pages): ?><a class="button secondary" href="<?= $e($basePath) ?>/usuarios?<?= $e(http_build_query(['q'=>$filters['q'],'cargo_id'=>$filters['cargo_id'],'ativo'=>$filters['ativo'],'pagina'=>$target])) ?>"><?= $label ?></a><?php endif; ?><?php endforeach; ?>
  </div></nav>
</section>
<p class="user-help">Use as ações da conta para editar seus dados ou controlar sua situação de acesso.</p>
<?php require __DIR__ . '/../layouts/rodape.php'; ?>
