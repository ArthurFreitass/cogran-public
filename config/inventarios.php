<?php
// Premissas técnicas da ERS: validar D09/D11/D14/D31 com PCP antes de produção.
// Sem tolerância institucional configurada, toda diferença não zero é FORA.
return ['contagem_cega'=>true,'tolerancia_modo'=>'NENHUMA',
    'tolerancia_quantidade'=>null,'tolerancia_percentual'=>null,
    'exigir_recontagem_fora'=>true,'versao'=>1];
