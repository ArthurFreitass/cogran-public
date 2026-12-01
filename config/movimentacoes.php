<?php
declare(strict_types=1);
// Salvaguarda técnica inicial; D18/D09 pendentes. Não é política oficial COGRAN.
// Sem cadastro RF048/períodos/alçadas, não liberar retroatividade ilimitada.
return ['timezone'=>'America/Sao_Paulo','retroatividade_dias'=>0,'fechado_ate'=>null,
    // D17: cinco minutos são proposta ilustrativa da ERS, ainda não política oficial.
    'janela_duplicidade_segundos'=>300,'validade_confirmacao_segundos'=>300];
