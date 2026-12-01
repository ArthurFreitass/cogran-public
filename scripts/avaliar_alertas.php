<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!in_array('--executar',$argv,true)){fwrite(STDERR,"Uso autorizado: php scripts/avaliar_alertas.php --executar\nAvalia condições e grava alertas/auditoria; não altera estoque. Agendar somente após implantação autorizada.\n");exit(1);}
require dirname(__DIR__).'/app/Core/Autoload.php';
try{$p=\Cogran\Core\Database::connect();$r=(new \Cogran\Services\AlertaService($p,require dirname(__DIR__).'/config/auth.php'))->daily();echo json_encode($r,JSON_THROW_ON_ERROR),PHP_EOL;}
catch(Throwable $e){fwrite(STDERR,"Avaliação não concluída. Verifique a estrutura e as condições de execução com o responsável.\n");exit(1);}
