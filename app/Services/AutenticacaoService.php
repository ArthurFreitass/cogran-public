<?php
declare(strict_types=1);
namespace Cogran\Services;

use Cogran\Models\Usuario;
use Cogran\Repositories\UsuarioRepository;
use Cogran\Repositories\SessaoRepository;
use Cogran\Repositories\AuditoriaRepository;
use Cogran\Repositories\CargoPermissaoRepository;
use PDO;
use Throwable;

final class AutenticacaoService
{
    private UsuarioRepository $users;
    private SessaoRepository $sessions;
    private AuditoriaRepository $audit;
    private $clock;
    private array $passwordErrors = [];
    private array $basePolicy;
    // Hash sem credencial utilizável; mantém password_verify em contas desconhecidas.
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    public function __construct(private PDO $pdo, private array $policy, ?callable $clock = null)
    {
        $this->basePolicy=$policy;
        $this->users = new UsuarioRepository($pdo);
        $this->sessions = new SessaoRepository($pdo);
        $this->audit = new AuditoriaRepository($pdo);
        $this->clock = $clock ?? static function (): int { return time(); };
    }

    private function atomic(callable $operation)
    {
        $this->pdo->beginTransaction();
        try {
            $this->policy=ParametroGlobalRuntime::auth($this->pdo,$this->basePolicy,gmdate('Y-m-d H:i:s',($this->clock)()));
            $result = $operation();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** AUT04/RF007 A1: uma senha atual incorreta também conta como falha de credencial. */
    private function failedCredential(array $user, int $now, string $action): void
    {
        $attempts = $user['bloqueado_ate'] !== null ? 1 : (int) $user['tentativas_falhas'] + 1;
        $attempts = min(255, $attempts);
        $until = $attempts >= $this->policy['tentativas'] ? gmdate('Y-m-d H:i:s', $now + $this->policy['bloqueio_segundos']) : null;
        $this->users->attempts((int) $user['id'], $attempts, $until);
        $this->audit->event((int) $user['id'], $action, 'NEGADO', gmdate('Y-m-d H:i:s', $now));
        if ($until !== null) {
            $this->audit->event((int) $user['id'], 'LOGIN_BLOQUEIO', 'NEGADO', gmdate('Y-m-d H:i:s', $now));
        }
    }

    public function login(string $login, string $password): ?string
    {
        return $this->atomic(function () use ($login, $password): ?string {
            $now = ($this->clock)();
            $date = gmdate('Y-m-d H:i:s', $now);
            $user = $this->users->byLogin($login);
            $valid = password_verify($password, $user['senha_hash'] ?? self::DUMMY_HASH);
            $blocked = $user && $user['bloqueado_ate'] !== null && strtotime($user['bloqueado_ate'] . ' UTC') > $now;
            if (!$user || !$user['ativo'] || !$user['cargo_ativo'] || $blocked) {
                $this->audit->event($user ? (int) $user['id'] : null, 'LOGIN_NEGADO', 'NEGADO', $date);
                return null;
            }
            if (!$valid) {
                $this->failedCredential($user, $now, 'LOGIN_FALHA');
                return null;
            }
            $this->users->attempts((int) $user['id'], 0, null);
            $token = bin2hex(random_bytes(32));
            $expires = gmdate('Y-m-d H:i:s', $now + min($this->policy['inatividade_segundos'], $this->policy['duracao_maxima_segundos']));
            $this->sessions->create((int) $user['id'], hash('sha256', $token), $date, $expires,$this->policy['inatividade_segundos']);
            $this->audit->event((int) $user['id'], 'LOGIN_SUCESSO', 'SUCESSO', $date);
            return $token;
        });
    }

    /** A mesma ordem de bloqueios (usuário, sessão) é usada em todas as ações. */
    private function inspect(string $token): ?array
    {
        $hash = hash('sha256', $token);
        $snapshot = $this->sessions->find($hash, false);
        if (!$snapshot) {
            return null;
        }
        $user = $this->users->byId((int) $snapshot['usuario_id']);
        $session = $this->sessions->find($hash);
        if (!$user || !$session || $session['encerrada_em'] !== null) {
            return null;
        }
        $now = ($this->clock)();
        $started = strtotime($session['iniciada_em'] . ' UTC');
        // A fotografia elimina a ambiguidade de dois eventos no mesmo segundo.
        // NULL/coluna ausente identifica sessão anterior à implantação M9.
        $sessionPolicy=$this->basePolicy;
        if(($session['inatividade_segundos_inicio']??null)!==null)$sessionPolicy['inatividade_segundos']=(int)$session['inatividade_segundos_inicio'];
        $last = strtotime($session['ultima_atividade_em'] . ' UTC');
        $reason = null;
        if (!$user['ativo'] || !$user['cargo_ativo']) {
            $reason = 'CONTA_DESATIVADA';
        } elseif ($now >= $started + $sessionPolicy['duracao_maxima_segundos']) {
            $reason = 'DURACAO_MAXIMA';
        } elseif ($now >= $last + $sessionPolicy['inatividade_segundos'] || $now >= strtotime($session['expira_em'] . ' UTC')) {
            $reason = 'INATIVIDADE';
        }
        if ($reason !== null) {
            $date = gmdate('Y-m-d H:i:s', $now);
            $this->sessions->close((int) $session['id'], $date, $reason);
            $this->audit->event((int) $user['id'], 'SESSAO_' . $reason, 'SUCESSO', $date);
            return null;
        }
        // Impede continuar testando a senha atual por uma sessão já aberta durante o bloqueio.
        if ($user['bloqueado_ate'] !== null && strtotime($user['bloqueado_ate'] . ' UTC') > $now) {
            $this->audit->event((int) $user['id'], 'SESSAO_BLOQUEADA', 'NEGADO', gmdate('Y-m-d H:i:s', $now));
            return null;
        }
        return [$user, $session, $sessionPolicy];
    }

    public function current(?string $token): ?Usuario
    {
        if ($token === null || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }
        return $this->atomic(function () use ($token): ?Usuario {
            $state = $this->inspect($token);
            if (!$state) {
                return null;
            }
            [$user, $session, $sessionPolicy] = $state;
            $now = ($this->clock)();
            $maximum = strtotime($session['iniciada_em'] . ' UTC') + $sessionPolicy['duracao_maxima_segundos'];
            $expires = min($maximum, $now + $sessionPolicy['inatividade_segundos']);
            $this->sessions->touch((int) $session['id'], gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $expires));
            $model = Usuario::fromRow($user);
            $model->expiraEm = $expires;
            return $model;
        });
    }

    /** RF002: consultar a validade não representa atividade nem renova prazos. */
    public function status(?string $token): ?Usuario
    {
        if ($token === null || !preg_match('/\A[a-f0-9]{64}\z/', $token)) return null;
        return $this->atomic(function () use ($token): ?Usuario {
            $state = $this->inspect($token);
            if (!$state) return null;
            [$user, $session, $sessionPolicy] = $state;
            $model = Usuario::fromRow($user);
            $model->expiraEm = min(
                strtotime($session['expira_em'] . ' UTC'),
                strtotime($session['ultima_atividade_em'] . ' UTC') + $sessionPolicy['inatividade_segundos'],
                strtotime($session['iniciada_em'] . ' UTC') + $sessionPolicy['duracao_maxima_segundos']
            );
            return $model;
        });
    }

    public function logout(string $token): void
    {
        $this->atomic(function () use ($token): void {
            $state = $this->inspect($token);
            if ($state) {
                [$user, $session] = $state;
                $date = gmdate('Y-m-d H:i:s', ($this->clock)());
                $this->sessions->close((int) $session['id'], $date, 'LOGOUT');
                $this->audit->event((int) $user['id'], 'LOGOUT', 'SUCESSO', $date);
            }
        });
    }

    public function changePassword(string $token, string $old, string $new): bool
    {
        $this->passwordErrors = [];
        return $this->atomic(function () use ($token, $old, $new): bool {
            $state = $this->inspect($token);
            if (!$state) {
                $this->passwordErrors = ['Sua sessão expirou ou o acesso foi bloqueado. Entre novamente quando permitido.'];
                return false;
            }
            [$user] = $state;
            $date = gmdate('Y-m-d H:i:s', ($this->clock)());
            $now = ($this->clock)();
            if (!password_verify($old, $user['senha_hash'])) {
                $this->failedCredential($user, $now, 'SENHA_ATUAL_FALHA');
                $this->passwordErrors = ['A senha atual está incorreta.'];
                return false;
            }
            $this->users->attempts((int) $user['id'], 0, null);
            $this->passwordErrors = PoliticaSenha::errors($new, $this->policy);
            // RF007 A3: as últimas cinco incluem a atual; eliminar duplicata do bootstrap.
            $history = array_unique(array_merge([$user['senha_hash']], $this->users->history((int) $user['id'], $this->policy['historico_senhas'] + 1)));
            foreach (array_slice(array_values($history), 0, $this->policy['historico_senhas']) as $hash) {
                if (password_verify($new, $hash)) {
                    $this->passwordErrors[] = 'Não reutilize uma das últimas ' . $this->policy['historico_senhas'] . ' senhas.';
                    break;
                }
            }
            if ($this->passwordErrors !== []) {
                $this->audit->event((int) $user['id'], 'SENHA_ALTERACAO', 'NEGADO', $date);
                return false;
            }
            $this->users->rememberPassword((int) $user['id'], $user['senha_hash'], $date);
            $this->users->password((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
            $this->sessions->closeUser((int) $user['id'], $date);
            $this->audit->event((int) $user['id'], 'SENHA_ALTERACAO', 'SUCESSO', $date);
            return true;
        });
    }

    public function permissions(int $userId): array
    {
        return (new CargoPermissaoRepository($this->pdo))->forUser($userId);
    }

    public function passwordErrors(): array
    {
        return $this->passwordErrors;
    }
    public function passwordPolicy(): array
    {
        return ParametroGlobalRuntime::auth($this->pdo,$this->basePolicy,gmdate('Y-m-d H:i:s',($this->clock)()));
    }

    public function denied(int $userId, string $permission): void
    {
        $this->atomic(function () use ($userId, $permission): void {
            $user = $this->users->byId($userId);
            $this->audit->event($user ? $userId : null, 'ACESSO_NEGADO', 'NEGADO', gmdate('Y-m-d H:i:s', ($this->clock)()), $permission);
        });
    }

    /** RN019: auditar a barreira sem renovar sessão nem registrar credenciais recebidas. */
    public function deniedRequest(?string $token, string $entity): void
    {
        $this->atomic(function () use ($token, $entity): void {
            $state = $token !== null && preg_match('/\A[a-f0-9]{64}\z/', $token) ? $this->inspect($token) : null;
            $this->audit->event($state ? (int) $state[0]['id'] : null, 'ACESSO_NEGADO', 'NEGADO', gmdate('Y-m-d H:i:s', ($this->clock)()), $entity);
        });
    }
}
