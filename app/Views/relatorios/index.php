<?php
use Cogran\Services\{RelatorioCatalogo,RelatorioApresentacao,ApresentacaoIndicadores};
use Cogran\Core\View;
require __DIR__.'/../layouts/cabecalho.php';
$csrf=\Cogran\Middleware\CsrfMiddleware::token();
require __DIR__.'/campos.php';
$hidden=static function(array $values)use($e):void{foreach($values as $key=>$value)if($value!==null&&$value!=='')echo '<input type="hidden" name="'.$e($key).'" value="'.$e((string)$value).'">';};
?>
<div class="m8-shell">
<header class="m8-heading"><div><span class="eyebrow">INFORMAÇÃO PARA DECIDIR</span><h1>Relatórios</h1><p>Consulte operações, acompanhe resultados e documente suas análises.</p></div><span class="m8-tag"><?= View::icon('shield') ?>Dados conforme seu acesso</span></header>
<nav class="m8-catalog" aria-label="Tipos de relatório">
<?php foreach($catalog as $type=>$entry): ?><a href="<?= $e($basePath.'/relatorios?relatorio='.$type) ?>" class="m8-report-link <?= $selected===$type?'is-selected':'' ?>" <?= $selected===$type?'aria-current="page"':'' ?>><span class="m8-report-icon"><?= View::icon($entry[2]) ?></span><span><strong><?= $e($entry[0]) ?></strong><small><?= $e($entry[1]) ?></small></span><?= View::icon('chevron') ?></a><?php endforeach; ?>
</nav>
<?php if($selected===''): ?>
<section class="m8-initial"><span class="m8-initial-icon"><?= View::icon('report') ?></span><span class="eyebrow">CENTRAL DE RELATÓRIOS</span><h2>Sua análise começa por uma seleção</h2><p>Escolha um relatório acima. Os filtros disponíveis serão apresentados para você definir o recorte dos dados.</p><div><span>01 · Selecione</span><span>02 · Configure</span><span>03 · Analise e compartilhe</span></div></section>
<?php else: ?>
<section class="m8-panel"><header class="m8-section-heading"><div><span class="eyebrow">CONFIGURE SUA CONSULTA</span><h2><?= $e($catalog[$selected][0]) ?></h2></div><span class="m8-caption">Datas no formato dia/mês/ano</span></header>
<form id="m8-generate" class="m7-filters m8-filters" action="<?= $e($basePath) ?>/relatorios/gerar" method="post" data-loading-form>
<input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="relatorio" value="<?= $e($selected) ?>">
<?php foreach(RelatorioCatalogo::filters($selected) as $key): $value=$input[$key]??($key==='data_inicio'?$defaultStart:($key==='data_fim'?$today:($key==='detalhe'?'ITENS':''))); ?>
<div class="field"><label for="m8-<?= $e($key) ?>"><?= $e($filterLabels[$key]) ?></label>
<?php if(str_starts_with($key,'data_')): ?><input id="m8-<?= $e($key) ?>" type="date" name="<?= $e($key) ?>" value="<?= $e($value) ?>" required>
<?php elseif($key==='inventario_id'): ?><input id="m8-<?= $e($key) ?>" type="number" name="<?= $e($key) ?>" value="<?= $e((string)$value) ?>" min="1" placeholder="Todos">
<?php else: $required=in_array($key,['fonte','entidade','detalhe'],true)||($selected==='CONSUMO'&&$key==='insumo_id'); ?><select id="m8-<?= $e($key) ?>" name="<?= $e($key) ?>" <?= $required?'required':'' ?>><option value=""><?= $required?'Selecione':'Todos' ?></option><?php foreach($choices[$key][1] as $id=>$label): ?><option value="<?= $e((string)$id) ?>" <?= (string)$value===(string)$id?'selected':'' ?>><?= $e($label) ?></option><?php endforeach; ?></select><?php endif; ?>
</div><?php endforeach; ?>
<button class="button primary" type="submit"><?= View::icon('stock-search') ?>Gerar relatório</button><a class="m7-reset" href="<?= $e($basePath.'/relatorios?relatorio='.$selected) ?>">Limpar filtros</a>
</form>
<?php if($selected==='CONSUMO'): ?><p class="m8-caption">A fonte do efetivo deve ser escolhida. Recortes incompatíveis permanecem identificados, sem soma de fontes ou rateio presumido.</p><?php elseif($selected==='HISTORICO'): ?><p class="m8-caption">Histórico dos registros operacionais. Para parâmetros, o período considera o início de vigência; horários de criação indisponíveis não são presumidos.</p><?php endif; ?>
</section>
<?php if($report===null): ?><section class="m8-ready"><h2>Filtros prontos para sua análise</h2><p>Defina o período e os critérios necessários. Clique em Gerar relatório para consultar os dados.</p></section>
<?php else: ?>
<section class="m8-results" aria-labelledby="m8-results-title">
<header class="m8-result-heading"><div><span class="eyebrow">RESULTADO DA CONSULTA</span><h2 id="m8-results-title"><?= $e($report['title']) ?></h2><p>Emitido em <?= $e(RelatorioApresentacao::cell('data_utc',$report['emitted'])) ?> · horário de Brasília</p></div><div class="m8-actions">
<?php if($report['canExport']): foreach(['CSV','XLSX'] as $format): ?><form method="post" action="<?= $e($basePath) ?>/relatorios/exportar"><?php $hidden(['_csrf'=>$csrf,'relatorio'=>$selected,'formato'=>$format]+$report['filters']); ?><button class="button secondary" type="submit"><?= View::icon('report') ?><?= $format ?></button></form><?php endforeach; endif; ?>
<form method="post" action="<?= $e($basePath) ?>/relatorios/imprimir" target="_blank"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="button secondary" type="submit"><?= View::icon('report') ?>Imprimir / PDF</button></form>
</div></header>
<div class="m8-filter-chips"><?php foreach($filterDescription as $text): ?><span><?= $e($text) ?></span><?php endforeach; ?></div>
<div class="m8-summaries"><div class="m8-summary"><span>Registros no recorte</span><strong><?= number_format($report['total'],0,',','.') ?></strong><small>Totais consideram todas as páginas</small></div><?php foreach($report['summary'] as $name=>$values): foreach($values as $unit=>$value): ?><div class="m8-summary"><span><?= $e($name) ?></span><strong><?= $e($value===null?'Não disponível':ApresentacaoIndicadores::number($value,$unit==='BRL'?2:4,$unit)) ?></strong><small><?= $value===null?'Base insuficiente ou recorte não comparável':$e($unit) ?></small></div><?php endforeach; endforeach; ?></div>
<?php if(!empty($report['warning'])): ?><p class="m8-notice" role="status"><?= $e($report['warning']) ?></p><?php endif; ?>
<div class="m8-table-heading"><p>Exibindo <?= count($report['rows']) ?> de <?= (int)$report['total'] ?> registros · página <?= (int)$report['page'] ?> de <?= (int)$report['pages'] ?></p>
<form class="m8-sort" method="post" action="<?= $e($basePath) ?>/relatorios/gerar"><?php $sortFilters=$report['filters'];unset($sortFilters['ordem'],$sortFilters['direcao']);$hidden(['_csrf'=>$csrf,'relatorio'=>$selected]+$sortFilters); ?><label class="sr-only" for="m8-order">Ordenar por</label><select id="m8-order" name="ordem"><?php foreach($report['columns'] as $key=>$label): if(in_array($selected,['ESTOQUE','CRITICO','CUSTOS'],true)&&!in_array($key,['id','codigo','nome','categoria','ativo'],true))continue; ?><option value="<?= $e($key) ?>" <?= ($report['filters']['ordem']??'id')===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach; ?></select><label class="sr-only" for="m8-direction">Direção da ordenação</label><select id="m8-direction" name="direcao"><option value="DESC" <?= ($report['filters']['direcao']??'DESC')==='DESC'?'selected':'' ?>>Decrescente</option><option value="ASC" <?= ($report['filters']['direcao']??'')==='ASC'?'selected':'' ?>>Crescente</option></select><button class="button secondary" type="submit">Ordenar</button></form></div>
<?php if(!$report['rows']): ?><div class="m8-empty"><?= View::icon('stock-search') ?><h3>Nenhum registro neste recorte</h3><p>Confira os filtros ou escolha outro período. Não foram criados dados para esta consulta.</p></div><?php else: ?>
<div class="m8-table" tabindex="0" role="region" aria-label="Dados do relatório, com rolagem horizontal"><table><thead><tr><?php foreach($report['columns'] as $key=>$label): ?><th scope="col"><?= $e($label) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($report['rows'] as $row): ?><tr><?php foreach($report['columns'] as $key=>$label): ?><td class="<?= is_numeric($row[$key]??null)?'m8-number':'' ?>"><?php if($key==='id'&&$row['href']): ?><a href="<?= $e($basePath.$row['href']) ?>" aria-label="Abrir registro de origem <?= $e((string)$row['id']) ?>"><?= $e((string)$row['id']) ?> ↗</a><?php else: ?><?= $e(RelatorioApresentacao::cell($key,$row[$key]??null,$row)) ?><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<footer class="m8-pagination" aria-label="Paginação dos resultados"><p>Página <?= (int)$report['page'] ?> / <?= (int)$report['pages'] ?></p><div><?php foreach(['Anterior'=>max(1,$report['page']-1),'Próxima'=>min($report['pages'],$report['page']+1)] as $label=>$page): ?><form method="post" action="<?= $e($basePath) ?>/relatorios/gerar"><?php $hidden(['_csrf'=>$csrf,'relatorio'=>$selected,'pagina'=>(string)$page]+$report['filters']); ?><button class="button secondary" type="submit" <?= $page===$report['page']?'disabled':'' ?>><?= $label ?></button></form><?php endforeach; ?></div></footer>
<p class="m8-source"><strong>Origem dos dados:</strong> <?= $e($report['source']) ?></p>
<p class="m8-caption">CSV/XLSX incluem todas as linhas filtradas, até <?= number_format($limits['max_exportacao'],0,',','.') ?> registros e 5 MiB, em nova emissão. A impressão utiliza esta página exatamente como foi emitida.</p>
</section><?php endif; endif; ?>
</div><?php require __DIR__.'/../layouts/rodape.php'; ?>
