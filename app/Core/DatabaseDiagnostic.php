<?php
declare(strict_types=1);
namespace Cogran\Core;

use PDOException;
use RuntimeException;
use Throwable;

/** Diagnóstico CLI: nunca retorna a mensagem original da exceção. */
final class DatabaseDiagnostic
{
    public static function category(Throwable $error): string
    {
        if ($error instanceof PDOException) {
            $driverCode = (int) ($error->errorInfo[1] ?? 0);
            switch ($driverCode) {
                case 1045:
                case 1698:
                    return 'Falha de autenticação no banco.';
                case 1049:
                    return 'Banco não encontrado.';
                case 1044:
                case 1142:
                case 1143:
                case 1227:
                    return 'Permissão insuficiente.';
                case 2002:
                case 2003:
                case 2006:
                case 2013:
                    return 'Falha de conexão.';
            }
            if ((string) $error->getCode() === '28000') {
                return 'Falha de autenticação no banco.';
            }
            return 'Falha na operação PDO; categoria não reconhecida.';
        }
        if ($error instanceof RuntimeException && $error->getCode() === 1) {
            return 'Falha de conexão TCP.';
        }
        if ($error instanceof RuntimeException && $error->getCode() === 2) {
            return 'Falha de conexão: serviço sem resposta inicial do protocolo MariaDB no prazo.';
        }
        return 'Falha interna no diagnóstico.';
    }

    public static function checkGreeting(string $host, string $port): void
    {
        // Uma porta TCP aberta não garante que o serviço esteja operacional.
        // Não envia usuário, senha, comandos SQL ou dados de autenticação.
        $address = strpos($host, ':') !== false ? '[' . $host . ']' : $host;
        $socket = @stream_socket_client('tcp://' . $address . ':' . $port, $number, $message, 3);
        if ($socket === false) {
            throw new RuntimeException('Falha TCP.', 1);
        }
        try {
            stream_set_timeout($socket, 3);
            $header = @fread($socket, 4);
            if ($header === false || strlen($header) < 4) {
                throw new RuntimeException('Resposta inicial ausente.', 2);
            }
        } finally {
            fclose($socket);
        }
    }
}
