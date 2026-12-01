<?php
declare(strict_types=1);
namespace Cogran\Core;

use RuntimeException;

final class Session
{
    public static function start(string $basePath, int $maximumLifetime = 43200, string $name = 'COGRANSESSID', ?string $directory = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if ($maximumLifetime < 1) throw new RuntimeException('Duração de sessão inválida.');
        // Evitar coleta nativa em 24 min antes da inatividade AUT05 de 30 min.
        // A validade continua sendo decidida no MariaDB, não pelo coletor do PHP.
        ini_set('session.gc_maxlifetime', (string)$maximumLifetime);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        if (ini_get('session.use_strict_mode') !== '1'
            || ini_get('session.use_only_cookies') !== '1'
            || ini_get('session.use_trans_sid') !== '0') {
            throw new RuntimeException('Não foi possível proteger a sessão.');
        }
        if(!preg_match('/\A[A-Z][A-Z0-9]{7,40}\z/',$name))throw new RuntimeException('Nome de sessão inválido.');
        if($directory!==null){if(!is_dir($directory)||is_link($directory))throw new RuntimeException('Diretório de sessão inválido.');session_save_path($directory);}
        session_name($name);
        $cookie = $_COOKIE[session_name()] ?? null;
        if ($cookie !== null && (!is_string($cookie) || !preg_match('/\A[a-zA-Z0-9,-]{1,128}\z/', $cookie))) {
            unset($_COOKIE[session_name()]);
        }
        session_set_cookie_params([
            'lifetime' => 0, 'path' => rtrim($basePath, '/') . '/',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new RuntimeException('Não foi possível iniciar a sessão.');
        }
    }

    public static function renew(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !session_regenerate_id(true)) {
            throw new RuntimeException('Não foi possível renovar a sessão.');
        }
        $_SESSION = [];
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $cookie['path'],
                'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Lax',
            ]);
            session_destroy();
        }
    }
}
