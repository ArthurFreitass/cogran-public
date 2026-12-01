<?php
declare(strict_types=1);
// Limites operacionais herdados; não são políticas industriais aprovadas pelo PCP.
$files=require __DIR__.'/importacoes.php';
$indicators=require __DIR__.'/indicadores.php';
return ['por_pagina'=>25,'max_exportacao'=>$files['max_exportacao'],'max_bytes'=>$files['max_bytes'],
    'validade_segundos'=>$files['validade_segundos'],'max_insumos'=>$indicators['max_insumos'],'max_movimentos'=>$indicators['max_movimentos'],
    'max_opcoes'=>500,'max_dias'=>$indicators['max_dias']];
