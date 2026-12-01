<?php
declare(strict_types=1);
namespace Cogran\Core;

use ErrorException;
use Throwable;

final class ErrorHandler
{
    public static function register(): void
    {
        ini_set('display_errors', '0');
        error_reporting(E_ALL);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        set_exception_handler(static function (Throwable $error): void {
            self::handle($error);
        });
    }

    public static function handle(Throwable $error): void
    {
        // Não registrar mensagem, parâmetros ou stack: podem conter credenciais.
        error_log('COGRAN: falha interna (' . get_class($error) . ').');
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (preg_match('~/api(?:/|$)~', $path)) {
            Response::json(['sucesso' => false, 'mensagem' => 'Não foi possível concluir a solicitação.'], 500);
            return;
        }
        Response::error('Não foi possível concluir a solicitação.', 500);
    }
}
