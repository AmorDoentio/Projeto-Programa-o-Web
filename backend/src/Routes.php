<?php

declare(strict_types=1);

namespace App;

use App\Controller\AuthController;
use App\Controller\AusenciaController;
use App\Controller\CargoController;
use App\Controller\DepartamentoController;
use App\Controller\FuncionarioController;
use App\Controller\UsuarioController;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

/**
 * Tabela de rotas da API.
 * Separada do Bootstrap para que um novo endpoint não exija
 * editar a composição de dependências.
 *
 * Cada controller entra como fábrica (callable): só é construído quando uma
 * rota dele casa. /health e caminhos inexistentes não abrem conexão com o
 * banco.
 */
final class Routes
{
    /**
     * @param callable(): FuncionarioController  $funcionarios
     * @param callable(): DepartamentoController $departamentos
     * @param callable(): CargoController        $cargos
     * @param callable(): AusenciaController     $ausencias
     * @param callable(): UsuarioController      $usuarios
     * @param callable(): AuthController         $auth
     */
    public static function register(
        Router $router,
        callable $funcionarios,
        callable $departamentos,
        callable $cargos,
        callable $ausencias,
        callable $usuarios,
        callable $auth,
        callable $painel,
    ): void {
        $router->get('/health', static fn (): Response => Response::json(['status' => 'ok']));

        // Login e sessão. Só /auth/login funciona sem sessão; as demais rotas
        // pedem o usuário ao abrir o controller e respondem 401 sem ele.
        $router->post('/auth/login', static fn (Request $request): Response => $auth()->login($request));
        $router->post('/auth/logout', static fn (Request $request): Response => $auth()->logout($request));
        $router->get('/auth/me', static fn (): Response => $auth()->me());
        $router->put('/auth/senha', static fn (Request $request): Response => $auth()->trocarSenha($request));

        $router->get('/painel', static fn (): Response => $painel()->index());
        $router->get('/funcionarios', static fn (Request $request): Response => $funcionarios()->index($request));
        $router->post('/funcionarios', static fn (Request $request): Response => $funcionarios()->store($request));

        $router->get(
            '/funcionarios/{id:int}',
            static fn (Request $request, array $params): Response => $funcionarios()->show((int) $params['id']),
        );
        $router->put(
            '/funcionarios/{id:int}',
            static fn (Request $request, array $params): Response
                => $funcionarios()->update($request, (int) $params['id']),
        );
        $router->delete(
            '/funcionarios/{id:int}',
            static fn (Request $request, array $params): Response => $funcionarios()->destroy((int) $params['id']),
        );
        $router->post(
            '/funcionarios/{id:int}/desligamento',
            static fn (Request $request, array $params): Response
                => $funcionarios()->desligar($request, (int) $params['id']),
        );

        $router->get(
            '/funcionarios/{id:int}/ausencias',
            static fn (Request $request, array $params): Response
                => $ausencias()->doFuncionario($request, (int) $params['id']),
        );
        $router->post(
            '/funcionarios/{id:int}/ausencias',
            static fn (Request $request, array $params): Response
                => $ausencias()->store($request, (int) $params['id']),
        );
        $router->get('/ausencias', static fn (Request $request): Response => $ausencias()->index($request));
        $router->get(
            '/ausencias/{id:int}',
            static fn (Request $request, array $params): Response => $ausencias()->show((int) $params['id']),
        );
        $router->put(
            '/ausencias/{id:int}',
            static fn (Request $request, array $params): Response => $ausencias()->update($request, (int) $params['id']),
        );
        $router->delete(
            '/ausencias/{id:int}',
            static fn (Request $request, array $params): Response => $ausencias()->destroy((int) $params['id']),
        );

        self::cadastro($router, '/departamentos', $departamentos);
        self::cadastro($router, '/cargos', $cargos);
        self::cadastro($router, '/usuarios', $usuarios);
    }

    /**
     * As cinco rotas de um cadastro simples (lista, cria, lê, altera, exclui).
     *
     * @param callable(): (DepartamentoController|CargoController|UsuarioController) $controller
     */
    private static function cadastro(Router $router, string $base, callable $controller): void
    {
        $router->get($base, static fn (): Response => $controller()->index());
        $router->post($base, static fn (Request $request): Response => $controller()->store($request));
        $router->get(
            $base . '/{id:int}',
            static fn (Request $request, array $params): Response => $controller()->show((int) $params['id']),
        );
        $router->put(
            $base . '/{id:int}',
            static fn (Request $request, array $params): Response => $controller()->update($request, (int) $params['id']),
        );
        $router->delete(
            $base . '/{id:int}',
            static fn (Request $request, array $params): Response => $controller()->destroy((int) $params['id']),
        );
    }
}
