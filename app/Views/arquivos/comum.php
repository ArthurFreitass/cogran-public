<?php use Cogran\Services\AutorizacaoService; use Cogran\Middleware\CsrfMiddleware; ?>
<nav class="m4-nav" aria-label="Arquivos"><a class="button secondary" href="<?= $e($basePath) ?>/arquivos">Modelos e instruções</a>
<?php if(AutorizacaoService::allows($permissions,'importar_arquivos')): ?><a class="button secondary" href="<?= $e($basePath) ?>/arquivos/importar">Importar arquivo</a><?php endif; ?>
<?php if(AutorizacaoService::allows($permissions,'importar_arquivos')||AutorizacaoService::allows($permissions,'consultar_trilha_auditoria','IMPORTACOES')): ?><a class="button secondary" href="<?= $e($basePath) ?>/arquivos/historico">Histórico e erros</a><?php endif; ?>
<?php if(AutorizacaoService::allows($permissions,'exportar_dados','CONSUMO')): ?><a class="button secondary" href="<?= $e($basePath) ?>/arquivos/exportar">Exportar consulta</a><?php endif; ?></nav>
<?php $hidden=static function(string $name,string $value)use($e):void{echo '<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';}; ?>
