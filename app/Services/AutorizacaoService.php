<?php
declare(strict_types=1);
namespace Cogran\Services;

final class AutorizacaoService
{
    public static function allows(array $permissions, string $code, ?string $scope = null): bool
    {
        if (!array_key_exists($code, $permissions)) {
            return false;
        }
        // Escopo NULL é irrestrito; um escopo específico nunca amplia o acesso.
        return $permissions[$code] === null || ($scope !== null && $permissions[$code] === $scope);
    }
}
