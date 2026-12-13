<?php

declare(strict_types=1);

namespace App;

use App\Controller\FuncionarioController;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

/**
 * Tabela de rotas da API.
 * Separada do Bootstrap para que um novo endpoint não exija
 * editar a composição de dependências.
 *
 * O controller entra como fábrica (callable): só é construído quando uma rota
 * de /funcionarios casa. /health e caminhos inexistentes não abrem conexão
 * com o banco.
 */
final class Routes
{
    /**
     * @param callable(): FuncionarioController $funcionarios
     */
    public static function register(Router $router, callable $funcionarios): void
    {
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
    }
}
