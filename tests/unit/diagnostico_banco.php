<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/Core/Autoload.php';
use Cogran\Core\DatabaseDiagnostic;

// Mensagens deliberadamente sensíveis devem ser descartadas pelo diagnóstico.
$expected = [
    1045 => 'Falha de autenticação no banco.',
    1698 => 'Falha de autenticação no banco.',
    1049 => 'Banco não encontrado.',
    1044 => 'Permissão insuficiente.',
    1142 => 'Permissão insuficiente.',
    2002 => 'Falha de conexão.',
    2013 => 'Falha de conexão.',
];
$checks = 0;
foreach ($expected as $code => $category) {
    $error = new PDOException('usuario_ficticio senha_ficticia SELECT dado_privado');
    $error->errorInfo = ['HY000', $code, 'detalhe_privado'];
    if (DatabaseDiagnostic::category($error) !== $category) {
        throw new RuntimeException('Classificação incorreta ou exposição da mensagem original.');
    }
    $checks++;
}
foreach ([new PDOException('segredo'), new RuntimeException('segredo'), new RuntimeException('segredo', 2)] as $error) {
    if (strpos(DatabaseDiagnostic::category($error), 'segredo') !== false) {
        throw new RuntimeException('Detalhe sensível exposto.');
    }
    $checks++;
}
echo "Verificações de diagnóstico aprovadas: $checks\n";
