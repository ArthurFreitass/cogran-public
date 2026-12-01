<?php
declare(strict_types=1);
namespace Cogran\Services;

final class PoliticaSenha
{
    /** Geração em memória; callback somente para testes determinísticos isolados. */
    public static function temporary(array $policy, array $history, ?callable $generate = null): string
    {
        $generate=$generate??static fn():string=>bin2hex(random_bytes(max(16,(int)ceil($policy['senha_minima']/2))));
        for($attempt=0;$attempt<10;$attempt++){
            $candidate=$generate();
            if(!is_string($candidate)||self::errors($candidate,$policy)!==[])continue;
            $reused=false;foreach($history as $hash)if(password_verify($candidate,$hash)){$reused=true;break;}
            if(!$reused)return $candidate;
        }
        throw new \RuntimeException('Não foi possível gerar uma credencial conforme a política vigente.');
    }

    /** AUT03/RNF017: contar caracteres Unicode; 72 bytes é o limite técnico bcrypt. */
    public static function errors(string $password, array $policy): array
    {
        if (!mb_check_encoding($password, 'UTF-8') || strpos($password, "\0") !== false) {
            return ['A senha deve conter texto UTF-8 válido, sem caracteres nulos.'];
        }
        $errors = [];
        if (mb_strlen($password, 'UTF-8') < $policy['senha_minima']) {
            $errors[] = 'Use pelo menos ' . $policy['senha_minima'] . ' caracteres na nova senha.';
        }
        if (strlen($password) > 72) {
            $errors[] = 'A senha ultrapassa o limite técnico de 72 bytes UTF-8. Reduza o tamanho.';
        }
        $normalized = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($password, 'UTF-8'));
        if (in_array($normalized, $policy['senhas_comuns'], true) || preg_match('/\A(.)\1+\z/us', $password)) {
            $errors[] = 'Esta senha é comum ou repetitiva. Escolha uma senha menos previsível.';
        }
        return $errors;
    }
}
