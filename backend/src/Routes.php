<?php

declare(strict_types=1);

namespace App;

use App\Controller\CargoController;
use App\Controller\DepartamentoController;
use App\Controller\FuncionarioController;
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
     */
    public static function register(
        Router $router,
        callable $funcionarios,
        callable $departamentos,
        callable $cargos,
    ): void {
        $router->get('/health', static fn (): Response => Response::json(['status' => 'ok']));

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

        self::cadastro($router, '/departamentos', $departamentos);
        self::cadastro($router, '/cargos', $cargos);
    }

    /**
     * As cinco rotas de um cadastro simples (lista, cria, lê, altera, exclui).
     *
     * @param callable(): (DepartamentoController|CargoController) $controller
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
