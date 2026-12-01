<?php
declare(strict_types=1);
namespace Cogran\Core;

use PDO;
use PDOException;

final class Database
{
    public static function connect(): PDO
    {
        if(LocalDemo::enabled())return LocalDemo::connect();
        $file = dirname(__DIR__, 2) . '/config/database.php';
        if (!is_file($file)) {
            throw new PDOException('Configuração de banco ausente. Copie config/database.example.php.');
        }
        $cfg = require $file;
        if (!is_array($cfg)) {
            throw new PDOException('Configuração de banco inválida.');
        }
        foreach (['host', 'port', 'name', 'username', 'password'] as $key) {
            if (!isset($cfg[$key]) || !is_string($cfg[$key])) {
                throw new PDOException('Configuração de banco incompleta.');
            }
        }
        foreach (['host', 'name'] as $key) {
            if ($cfg[$key] === '' || preg_match('/[;\x00-\x1f]/', $cfg[$key])) {
                throw new PDOException('Configuração de banco inválida.');
            }
        }
        if (!ctype_digit($cfg['port']) || (int) $cfg['port'] < 1 || (int) $cfg['port'] > 65535) {
            throw new PDOException('Porta do banco inválida.');
        }
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $cfg['host'], $cfg['port'], $cfg['name']);
        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }
}
