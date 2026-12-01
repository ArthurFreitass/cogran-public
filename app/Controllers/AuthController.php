<?php
declare(strict_types=1);
namespace Cogran\Controllers;

use Cogran\Core\{Database, Response, Session, View};
use Cogran\Middleware\{AutenticacaoMiddleware, CsrfMiddleware, PermissaoMiddleware};
use Cogran\Models\Usuario;
use Cogran\Services\AutenticacaoService;

final class AuthController
{
    private ?AutenticacaoService $service = null;

    public function __construct(private string $basePath, private array $policy, ?AutenticacaoService $service = null)
    {
        $this->service = $service;
    }

    private function deniedRequest(string $entity): void
    {
        $token = $_SESSION['auth_token'] ?? null;
        $this->auth()->deniedRequest(is_string($token) ? $token : null, $entity);
    }

    private function auth(): AutenticacaoService
    {
        if ($this->service === null) {
            $this->service = new AutenticacaoService(Database::connect(), $this->policy);
        }
        return $this->service;
    }

    private function redirect(string $path): void
    {
        header('Location: ' . rtrim($this->basePath, '/') . $path, true, 303);
    }

    private function render(string $view, array $data = []): void
    {
        if($view==='auth/alterar-senha')$data['policy']=$this->auth()->passwordPolicy();
        View::render($view, $data + ['basePath' => rtrim($this->basePath, '/'), 'policy' => $this->policy]);
    }

    private function csrf(): bool
    {
        if (!CsrfMiddleware::valid($_POST['_csrf'] ?? null)) {
            $this->deniedRequest('csrf'); // RN019, complemento ERS v0.2, §7.6.
            Response::error('Sua solicitação expirou. Atualize a página e tente novamente.', 403);
            return false;
        }
        return true;
    }

    private function user(bool $allowPassword = false): ?Usuario
    {
        $user = isset($_SESSION['auth_token']) ? AutenticacaoMiddleware::user($this->auth()) : null;
        if (!$user) {
            $this->deniedRequest('rota_privada');
            Session::destroy();
            $this->redirect('/login?aviso=sessao');
            return null;
        }
        if ($user->trocaObrigatoria && !$allowPassword) {
            $this->redirect('/alterar-senha');
            return null;
        }
        return $user;
    }

    public function showLogin(): void
    {
        if (isset($_SESSION['auth_token']) && AutenticacaoMiddleware::user($this->auth())) {
            $this->redirect('/dashboard');
            return;
        }
        unset($_SESSION['auth_token']);
        $this->render('auth/login');
    }

    public function login(): void
    {
        if (!$this->csrf()) {
            return;
        }
        $login = is_string($_POST['login'] ?? null) ? trim($_POST['login']) : '';
        $password = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
        if ($login === '' || mb_strlen($login) > 60 || $password === '' || strlen($password) > 72) {
            http_response_code(422);
            $this->render('auth/login', ['error' => 'Informe um usuário válido e sua senha.', 'login' => $login]);
            return;
        }
        $token = $this->auth()->login($login, $password);
        if ($token === null) {
            http_response_code(401);
            $this->render('auth/login', ['error' => 'Não foi possível entrar. Confira suas credenciais ou tente mais tarde.', 'login' => $login]);
            return;
        }
        if (isset($_SESSION['auth_token'])) {
            $this->auth()->logout($_SESSION['auth_token']);
        }
        Session::renew();
        $_SESSION['auth_token'] = $token;
        $this->redirect('/dashboard');
    }

    public function logout(): void
    {
        if (!$this->csrf()) {
            return;
        }
        if (isset($_SESSION['auth_token'])) {
            $this->auth()->logout($_SESSION['auth_token']);
        }
        Session::destroy();
        $this->redirect('/login?aviso=saiu');
    }

    public function passwordForm(): void
    {
        if ($user = $this->user(true)) {
            $this->render('auth/alterar-senha', ['user' => $user, 'title' => 'Alterar senha']);
        }
    }

    public function changePassword(): void
    {
        if (!$this->csrf() || !($user = $this->user(true))) {
            return;
        }
        $old = is_string($_POST['senha_atual'] ?? null) ? $_POST['senha_atual'] : '';
        $new = is_string($_POST['nova_senha'] ?? null) ? $_POST['nova_senha'] : '';
        $confirm = is_string($_POST['confirmacao'] ?? null) ? $_POST['confirmacao'] : '';
        $errors = [];
        if ($new !== $confirm) {
            $errors[] = 'A confirmação não corresponde à nova senha.';
        } elseif (strlen($old) > 72) {
            $errors[] = 'A senha atual ultrapassa o limite técnico de 72 bytes.';
        } elseif (!$this->auth()->changePassword($_SESSION['auth_token'], $old, $new)) {
            $errors = $this->auth()->passwordErrors();
        }
        if ($errors !== []) {
            http_response_code(422);
            $this->render('auth/alterar-senha', ['user' => $user, 'title' => 'Alterar senha', 'error' => implode(' ', $errors)]);
            return;
        }
        Session::destroy();
        $this->redirect('/login?aviso=senha');
    }

    public function dashboard(): void
    {
        if (!($user = $this->user())) {
            return;
        }
        $permissions = $this->auth()->permissions($user->id);
        // O painel desta etapa não consulta dados operacionais em nenhum escopo.
        $scope = $permissions['visualizar_dashboard'] ?? null;
        if (!PermissaoMiddleware::allows($permissions, 'visualizar_dashboard', $scope)) {
            $this->auth()->denied($user->id, 'visualizar_dashboard');
            Response::error('Seu perfil não tem permissão para acessar o painel. Use Alterar senha ou encerre a sessão.', 403);
            return;
        }
        $this->render('dashboard/index', ['user' => $user, 'permissions' => $permissions, 'scope' => $scope, 'title' => 'Visão geral do PCP']);
    }

    public function sessionStatus(): void
    {
        $token = $_SESSION['auth_token'] ?? null;
        $user = $this->auth()->status(is_string($token) ? $token : null);
        if (!$user) {
            $this->deniedRequest('estado_sessao');
            Session::destroy();
            Response::json(['sucesso' => false, 'mensagem' => 'Sessão expirada. Entre novamente.'], 401);
            return;
        }
        Response::json(['sucesso' => true, 'segundosRestantes' => max(0, $user->expiraEm - time())]);
    }

    public function renew(): void
    {
        if (!$this->csrf()) {
            return;
        }
        $user = isset($_SESSION['auth_token']) ? AutenticacaoMiddleware::user($this->auth()) : null;
        if (!$user) {
            $this->deniedRequest('renovar_sessao');
            Session::destroy();
            Response::json(['sucesso' => false, 'mensagem' => 'Sessão expirada. Entre novamente.'], 401);
            return;
        }
        Response::json(['sucesso' => true, 'segundosRestantes' => max(0, $user->expiraEm - time())]);
    }
}
