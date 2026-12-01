<?php
// Recebe somente filtros permitidos; o serviço de origem revalida RBAC/escopo.
if(\Cogran\Services\AutorizacaoService::allows($permissions??[],'exportar_dados',$sourceExport==='CONSUMO'?'CONSUMO':$sourceExport)):
$allowedExport=\Cogran\Services\ExportacaoService::filters($sourceExport);
?>
<form method="post" action="<?= $e($basePath) ?>/arquivos/exportar" class="m4-nav" aria-label="Exportar consulta filtrada">
<input type="hidden" name="_csrf" value="<?= $e(\Cogran\Middleware\CsrfMiddleware::token()) ?>"><input type="hidden" name="conjunto" value="<?= $e($sourceExport) ?>">
<?php foreach($filtersExport as $field=>$value): if(in_array($field,$allowedExport,true)&&is_string($value)): ?><input type="hidden" name="<?= $e($field) ?>" value="<?= $e($value) ?>"><?php endif; endforeach; ?>
<button class="button secondary" name="formato" value="CSV">Exportar CSV</button><button class="button secondary" name="formato" value="XLSX">Exportar XLSX</button></form>
<?php endif; ?>
