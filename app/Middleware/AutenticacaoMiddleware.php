<?php
declare(strict_types=1);
namespace Cogran\Middleware;

use Cogran\Models\Usuario;
use Cogran\Services\AutenticacaoService;

final class AutenticacaoMiddleware
{
    public static function user(AutenticacaoService $auth): ?Usuario
    {
        $token = $_SESSION['auth_token'] ?? null;
        return $auth->current(is_string($token) ? $token : null);
    }
}
