<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Acesso;
use App\Domain\Usuario;
use App\Http\Request;
use App\Http\Response;
use App\Http\UsuarioPresenter;
use App\Service\AuthService;

/**
 * POST /auth/login, POST /auth/logout, GET /auth/me e PUT /auth/senha.
 *
 * O token vai num cookie HttpOnly e SameSite=Strict: o JavaScript da página
 * não o lê (um XSS não o rouba) e o navegador não o envia em pedidos que
 * partem de outro site (CSRF). Secure entra quando a conexão é HTTPS.
 */
final class AuthController
{
    public const COOKIE = 'sessao';

    /**
     * @param callable(): Usuario $usuario o usuário logado (401 se não houver)
     */
    public function __construct(
        private readonly AuthService $service,
        private $usuario,
    ) {
    }

    public function login(Request $request): Response
    {
        [$token, $usuario] = $this->service->entrar($request->json());

        return Response::json(['data' => UsuarioPresenter::toArray($usuario)])
            ->withHeaders(['Set-Cookie' => $this->cookie($token, 8 * 3600, $request)]);
    }

    public function logout(Request $request): Response
    {
        $this->service->sair($request->cookie(self::COOKIE));

        return Response::noContent()->withHeaders(['Set-Cookie' => $this->cookie('', 0, $request)]);
    }

    public function me(): Response
    {
        return Response::json(['data' => UsuarioPresenter::toArray(($this->usuario)())]);
    }

    public function trocarSenha(Request $request): Response
    {
        $this->service->trocarSenha(($this->usuario)(), $request->cookie(self::COOKIE), $request->json());

        return Response::noContent();
    }

    /** Usuário da sessão do pedido; 401 se não houver. Usado pelo Bootstrap. */
    public static function exigirUsuario(AuthService $service, Request $request): Usuario
    {
        return $service->usuarioDaSessao($request->cookie(self::COOKIE)) ?? throw Acesso::naoAutenticado();
    }

    private function cookie(string $valor, int $segundos, Request $request): string
    {
        return sprintf(
            '%s=%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Strict%s',
            self::COOKIE,
            $valor,
            $segundos,
            $request->seguro() ? '; Secure' : '',
        );
    }
}
