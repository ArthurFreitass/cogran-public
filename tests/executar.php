<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('zend.exception_ignore_args','1');
// Lista explícita: estes testes usam fixtures SQLite/objetos em memória.
// Não inclui diagnósticos do banco configurado, fixtures HTTP de servidor ou MariaDB.
$files=[
    'unit/politica_senha.php','unit/sessao.php','unit/views_auth.php','unit/icones.php',
    'unit/diagnostico_banco.php','unit/decimal_estoque.php','unit/calculos_consumo.php','unit/planilhas_m6.php',
    'integration/infraestrutura.php','integration/autenticacao.php','integration/sessoes.php',
    'integration/usuarios.php','integration/edicao_usuarios.php','integration/situacao_usuarios.php',
    'integration/cargos.php','integration/redefinicao_senhas.php','integration/auditoria_m1.php',
    'integration/recuperacao_admin_cli.php','integration/protocolo_recuperacao_cli.php',
    'integration/cadastro_insumos.php','integration/edicao_insumos.php','integration/consulta_insumos.php',
    'integration/classificacao_insumos.php','integration/reposicao_insumos.php','integration/situacao_insumos.php',
    'integration/entradas.php','integration/saidas.php','integration/perdas.php','integration/devolucoes.php',
    'integration/estornos.php','integration/consumo_manual.php','integration/historico_movimentacoes.php',
    'integration/duplicidade_m3.php','integration/inventario_rf024.php','integration/inventario_rf025_026.php',
    'integration/inventario_rf027.php','integration/inventario_rf028.php','integration/inventario_rf029.php',
    'integration/inventario_rf030.php','integration/achados_m4.php','integration/auditoria_m4.php',
    'integration/trilhas_tratamento.php','integration/producao_rf031.php','integration/parametros_faixas_rf033.php',
    'integration/confirmacao_unica_rf032.php','integration/consumo_efetivo.php','integration/confirmacao_consumo.php',
    'integration/elegibilidade_consumo.php','integration/seguranca_m5.php','integration/importacao_m6.php',
    'integration/decimais_m6.php','integration/indicadores_m7.php','integration/alertas_m7.php',
    'integration/relatorios_m8.php','integration/parametros_m9.php','integration/auditoria_m9.php',
];
$failed=[];$passed=0;
foreach($files as $file){
    $path=__DIR__.'/'.$file;
    if(!is_file($path)){$failed[]=$file;echo 'AUSENTE '.$file,PHP_EOL;continue;}
    $process=proc_open([PHP_BINARY,$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true]);
    if(!is_resource($process)){$failed[]=$file;continue;}
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    $code=proc_close($process);
    if($code!==0){$failed[]=$file;echo 'FALHA '.$file,PHP_EOL;fwrite(STDERR,$out.$err);}
    else{$passed++;echo 'OK '.$file,PHP_EOL;}
}
echo json_encode(['arquivos_aprovados'=>$passed,'arquivos_reprovados'=>count($failed),'falhas'=>$failed,
    'isolamento'=>'SQLite em memoria e objetos sinteticos; sem conexao aos bancos configurados'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
exit($failed?1:0);
