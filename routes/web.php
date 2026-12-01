<?php
declare(strict_types=1);
$auth = new \Cogran\Controllers\AuthController($config['base_path'] ?? '/cogran/public', require COGRAN_ROOT . '/config/auth.php');
$router->get('/', [$auth, 'showLogin']);
$router->get('/login', [$auth, 'showLogin']);
$router->post('/login', [$auth, 'login']);
$router->post('/logout', [$auth, 'logout']);
$router->post('/renovar-sessao', [$auth, 'renew']);
$router->get('/estado-sessao', [$auth, 'sessionStatus']);
$router->get('/alterar-senha', [$auth, 'passwordForm']);
$router->post('/alterar-senha', [$auth, 'changePassword']);
$panel=new \Cogran\Controllers\DashboardController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$reports=new \Cogran\Controllers\RelatorioController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$router->get('/relatorios',[$reports,'handle']);
foreach(['gerar','exportar','imprimir'] as $mode)$router->post('/relatorios/'.$mode,static function()use($reports,$mode):void{$reports->handle($mode);});
foreach(['/dashboard'=>'dashboard','/alertas'=>'alertas','/cronograma'=>'cronograma'] as $url=>$mode)$router->get($url,static function()use($panel,$mode):void{$panel->handle($mode);});
foreach(['/alertas/avaliar'=>'avaliar','/alertas/reconhecer'=>'reconhecer','/alertas/prazos'=>'configurar'] as $url=>$mode)$router->post($url,static function()use($panel,$mode):void{$panel->handle($mode);});
$users = new \Cogran\Controllers\UsuarioController($config['base_path'] ?? '/cogran/public', require COGRAN_ROOT . '/config/auth.php');
$router->get('/usuarios', [$users, 'index']);
$administration=new \Cogran\Controllers\AdministracaoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$auditing=new \Cogran\Controllers\AuditoriaController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$router->get('/administracao',[$administration,'handle']);
$setting=static function()use($administration):void{$administration->handle('parametro');};
$router->get('/administracao/parametro',$setting);$router->post('/administracao/parametro',$setting);
$router->get('/auditoria',[$auditing,'handle']);
$router->get('/auditoria/detalhes',static function()use($auditing):void{$auditing->handle('detalhes');});
$router->post('/auditoria/exportar',static function()use($auditing):void{$auditing->handle('exportar');});
$router->get('/usuarios/novo', [$users, 'newForm']);
$router->post('/usuarios', [$users, 'create']);
$router->get('/usuarios/editar', [$users, 'editForm']);
$router->post('/usuarios/editar', [$users, 'update']);
$router->get('/usuarios/situacao', [$users, 'stateForm']);
$router->post('/usuarios/situacao', [$users, 'changeState']);
$router->get('/usuarios/redefinir-senha', [$users, 'resetForm']);
$router->post('/usuarios/redefinir-senha', [$users, 'resetPassword']);
$roles = new \Cogran\Controllers\CargoPermissaoController($config['base_path'] ?? '/cogran/public', require COGRAN_ROOT . '/config/auth.php');
$router->get('/cargos', [$roles, 'index']);
$router->get('/cargos/novo', [$roles, 'newForm']);
$router->post('/cargos/novo', [$roles, 'create']);
$router->get('/cargos/editar', [$roles, 'editForm']);
$router->post('/cargos/editar', [$roles, 'update']);
$router->get('/cargos/clonar', [$roles, 'cloneForm']);
$router->post('/cargos/clonar', [$roles, 'cloneRole']);
$router->get('/cargos/inativar', [$roles, 'deactivateForm']);
$router->post('/cargos/inativar', [$roles, 'deactivate']);

$catalogs=new \Cogran\Controllers\CatalogoInsumoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
foreach(['/categorias'=>'categoria','/unidades-medida'=>'unidade_medida'] as $path=>$type){
    $router->get($path,static function()use($catalogs,$type):void{$catalogs->handle($type,'list');});
    foreach(['/novo'=>'new','/editar'=>'edit'] as $suffix=>$mode){
        $handler=static function()use($catalogs,$type,$mode):void{$catalogs->handle($type,$mode);};
        $router->get($path.$suffix,$handler);$router->post($path.$suffix,$handler);
    }
}
$categoryOff=static function()use($catalogs):void{$catalogs->handle('categoria','deactivate');};
$router->get('/categorias/inativar',$categoryOff);$router->post('/categorias/inativar',$categoryOff);
$items=new \Cogran\Controllers\InsumoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$router->get('/insumos',static function()use($items):void{$items->handle('list');});
$itemNew=static function()use($items):void{$items->handle('new');};
$router->get('/insumos/novo',$itemNew);$router->post('/insumos/novo',$itemNew);
$operations=new \Cogran\Controllers\InsumoOperacaoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
foreach(['/insumos/consulta'=>'search','/insumos/detalhes'=>'detail'] as $url=>$mode)$router->get($url,static function()use($operations,$mode):void{$operations->handle($mode);});
foreach(['/insumos/editar'=>'edit','/insumos/situacao'=>'state','/insumos/parametros'=>'params'] as $url=>$mode){$handler=static function()use($operations,$mode):void{$operations->handle($mode);};$router->get($url,$handler);$router->post($url,$handler);}

$movements=new \Cogran\Controllers\MovimentacaoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$router->get('/movimentacoes',static function()use($movements):void{$movements->handle();});
$entry=static function()use($movements):void{$movements->handle();};
$router->get('/movimentacoes/entrada',$entry);$router->post('/movimentacoes/entrada',$entry);
$router->get('/movimentacoes/detalhes',static function()use($movements):void{$movements->handle('detail');});
$exit=static function()use($movements):void{$movements->handle('exit');};
$router->get('/movimentacoes/saida',$exit);$router->post('/movimentacoes/saida',$exit);
$router->get('/movimentacoes/saida/detalhes',static function()use($movements):void{$movements->handle('exit-detail');});
$complement=new \Cogran\Controllers\MovimentacaoComplementarController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$loss=static function()use($complement):void{$complement->handle('PERDA');};
$router->get('/movimentacoes/perda',$loss);$router->post('/movimentacoes/perda',$loss);
$return=static function()use($complement):void{$complement->handle('DEVOLUCAO');};
$router->get('/movimentacoes/devolucao',$return);$router->post('/movimentacoes/devolucao',$return);
$consume=static function()use($complement):void{$complement->handle('CONSUMO');};
$router->get('/movimentacoes/consumo',$consume);$router->post('/movimentacoes/consumo',$consume);
$reverse=static function()use($complement):void{$complement->handle('ESTORNO');};
$router->get('/movimentacoes/estorno',$reverse);$router->post('/movimentacoes/estorno',$reverse);
$history=new \Cogran\Controllers\HistoricoMovimentacaoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$router->get('/movimentacoes/historico',static function()use($history):void{$history->handle();});
$router->get('/movimentacoes/historico/detalhes',static function()use($history):void{$history->handle(true);});

$inventories=new \Cogran\Controllers\InventarioController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
foreach(['/inventarios'=>'index','/inventarios/historico'=>'historico','/inventarios/detalhes'=>'detalhe','/inventarios/divergencias'=>'divergencias','/inventarios/divergencias/detalhes'=>'analise'] as $url=>$mode)$router->get($url,static function()use($inventories,$mode):void{$inventories->handle($mode);});
foreach(['/inventarios/novo'=>'novo','/inventarios/contagem'=>'contagem','/inventarios/encerrar'=>'encerrar'] as $url=>$mode){$handler=static function()use($inventories,$mode):void{$inventories->handle($mode);};$router->get($url,$handler);$router->post($url,$handler);}
foreach(['/inventarios/iniciar'=>'iniciar','/inventarios/cancelar'=>'cancelar','/inventarios/divergencias/classificar'=>'classificar'] as $url=>$mode)$router->post($url,static function()use($inventories,$mode):void{$inventories->handle($mode);});
$adjustments=new \Cogran\Controllers\AjusteController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
$router->get('/ajustes',static function()use($adjustments):void{$adjustments->handle();});
$router->get('/ajustes/detalhes',static function()use($adjustments):void{$adjustments->handle('detalhe');});
$adjustNew=static function()use($adjustments):void{$adjustments->handle('novo');};$router->get('/ajustes/novo',$adjustNew);$router->post('/ajustes/novo',$adjustNew);
$router->post('/ajustes/decidir',static function()use($adjustments):void{$adjustments->handle('decidir');});
$router->post('/ajustes/complementar',static function()use($adjustments):void{$adjustments->handle('complementar');});

$consumption=new \Cogran\Controllers\ConsumoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
foreach(['/consumo'=>'index','/consumo/producao'=>'detalhe','/consumo/parametros/historico'=>'historico','/consumo/comparar'=>'comparar','/consumo/revisao'=>'revisao'] as $url=>$mode)$router->get($url,static function()use($consumption,$mode):void{$consumption->handle($mode);});
foreach(['/consumo/producao/nova'=>'novo','/consumo/producao/corrigir'=>'corrigir','/consumo/parametros'=>'parametros','/consumo/efetivo'=>'efetivo'] as $url=>$mode){$handler=static function()use($consumption,$mode):void{$consumption->handle($mode);};$router->get($url,$handler);$router->post($url,$handler);}
foreach(['/consumo/producao/confirmar'=>'confirmar','/consumo/producao/reanalisar'=>'reanalisar','/consumo/producao/anular'=>'anular'] as $url=>$mode)$router->post($url,static function()use($consumption,$mode):void{$consumption->handle($mode);});

$files=new \Cogran\Controllers\ImportacaoController($config['base_path']??'/cogran/public',require COGRAN_ROOT.'/config/auth.php');
foreach(['/arquivos'=>'index','/arquivos/modelo'=>'modelo','/arquivos/previa'=>'previa','/arquivos/historico'=>'historico','/arquivos/detalhes'=>'detalhes','/arquivos/erros'=>'erros'] as $url=>$mode)$router->get($url,static function()use($files,$mode):void{$files->handle($mode);});
foreach(['/arquivos/importar'=>'importar','/arquivos/exportar'=>'exportar'] as $url=>$mode){$handler=static function()use($files,$mode):void{$files->handle($mode);};$router->get($url,$handler);$router->post($url,$handler);}
foreach(['/arquivos/confirmar'=>'confirmar','/arquivos/cancelar'=>'cancelar'] as $url=>$mode)$router->post($url,static function()use($files,$mode):void{$files->handle($mode);});
