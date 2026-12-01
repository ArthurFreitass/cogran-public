<?php
// ERS v0.1 (03/11/2026), pp. 16–19: AUT03–AUT05 e RF007.
// Premissas do rascunho, ainda sujeitas a D21 e à aprovação PCP/equipe. Sem segredos.
return [
    'tentativas' => 5,
    'bloqueio_segundos' => 900,
    'inatividade_segundos' => 1800,
    'duracao_maxima_segundos' => 43200,
    'senha_minima' => 10,
    'historico_senhas' => 5,
    // Lista local inicial para AUT03; cobertura e manutenção pendentes de D21.
    'senhas_comuns' => [
        '1234567890', '12345678901', '12345678910', '123456789012', '0123456789',
        'abcdefghij', 'qwertyuiop', 'password', 'password123', 'password1234',
        'password12345', 'senha123', 'senha12345', 'senha123456',
        'cogran123', 'cogran12345', 'administrador',
    ],
];
