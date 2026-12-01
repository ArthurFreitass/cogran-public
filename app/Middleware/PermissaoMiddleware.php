<?php
declare(strict_types=1);
namespace Cogran\Middleware;

use Cogran\Services\AutorizacaoService;

final class PermissaoMiddleware
{
    public static function allows(array $permissions, string $code, ?string $scope = null): bool
    {
        return AutorizacaoService::allows($permissions, $code, $scope);
    }
}
