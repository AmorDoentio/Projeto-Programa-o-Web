<?php

declare(strict_types=1);

use App\Exception\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Routes;

/**
 * O roteador e a tabela de rotas, sem servidor HTTP.
 *
 * Dois pontos fixados aqui: (1) {id:int} recusa valor não numérico antes de
 * qualquer consulta; (2) o controller é uma fábrica, então /health e 404 não
 * constroem o controller nem abrem conexão com o banco.
 */

function pedidoDeTeste(string $metodo, string $caminho): Request
{
    $_SERVER['REQUEST_METHOD'] = $metodo;
    $_SERVER['REQUEST_URI'] = $caminho;
    $_SERVER['CONTENT_TYPE'] = 'application/json';

    return Request::fromGlobals();
}

function testeRotas(): int
{
    $casos = 0;
    $construcoes = 0;

    $router = new Router();

    $fabrica = static function () use (&$construcoes): never {
        $construcoes++;

        throw new RuntimeException('a fábrica não deveria ser chamada');
    };
    Routes::register($router, $fabrica, $fabrica, $fabrica, $fabrica, $fabrica, $fabrica, $fabrica);

    $health = $router->dispatch(pedidoDeTeste('GET', '/health'));
    afirmarIgual(200, $health->status, '/health responde 200');
    $casos++;
    afirmarIgual(0, $construcoes, '/health não constrói o controller nem abre PDO');
    $casos++;

    $ausente = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/funcionarios/abc')));
    afirmar(
        'id não numérico não casa com {id:int}',
        $ausente instanceof HttpException
            && $ausente->status() === 404
            && $ausente->errorCode() === 'route_not_found',
        'recebi ' . $ausente::class,
    );
    $casos++;
    afirmarIgual(0, $construcoes, 'e o controller segue sem ser construído');
    $casos++;

    $disparou = capturar(static fn (): Response => $router->dispatch(pedidoDeTeste('GET', '/funcionarios')));
    afirmar(
        'a fábrica é chamada quando a rota casa',
        $disparou instanceof RuntimeException,
        'recebi ' . $disparou::class,
    );
    $casos++;
    afirmarIgual(1, $construcoes, 'uma única vez por requisição');
    $casos++;

    $tipoInvalido = capturar(static function (): void {
        (new Router())->get('/x/{id:uuid}', static fn (): Response => Response::json([]));
    });
    afirmar(
        'tipo de parâmetro desconhecido falha no registro da rota',
        $tipoInvalido instanceof InvalidArgumentException,
        'recebi ' . $tipoInvalido::class,
    );
    $casos++;

    // Defeito 11: HEAD usa a rota do GET; OPTIONS só conhece caminhos reais.
    $cabeca = $router->dispatch(pedidoDeTeste('HEAD', '/health'));
    afirmarIgual(200, $cabeca->status, 'HEAD /health responde como o GET');
    $casos++;

    afirmarIgual(
        ['GET', 'POST', 'HEAD', 'OPTIONS'],
        $router->methodsFor('/funcionarios'),
        'methodsFor lista os verbos de /funcionarios com HEAD e OPTIONS',
    );
    $casos++;
    afirmarIgual(
        ['GET', 'PUT', 'DELETE', 'HEAD', 'OPTIONS'],
        $router->methodsFor('/funcionarios/7'),
        'methodsFor lista os verbos de /funcionarios/{id}',
    );
    $casos++;
    afirmarIgual(
        ['POST', 'OPTIONS'],
        $router->methodsFor('/funcionarios/7/desligamento'),
        'o desligamento só aceita POST',
    );
    $casos++;
    afirmarIgual(
        [['GET', 'POST', 'HEAD', 'OPTIONS'], ['GET', 'PUT', 'DELETE', 'HEAD', 'OPTIONS']],
        [$router->methodsFor('/departamentos'), $router->methodsFor('/cargos/3')],
        'departamentos e cargos têm as rotas de um cadastro',
    );
    $casos++;
    afirmarIgual(
        [
            ['GET', 'POST', 'HEAD', 'OPTIONS'],
            ['GET', 'HEAD', 'OPTIONS'],
            ['GET', 'PUT', 'DELETE', 'HEAD', 'OPTIONS'],
        ],
        [
            $router->methodsFor('/funcionarios/7/ausencias'),
            $router->methodsFor('/ausencias'),
            $router->methodsFor('/ausencias/3'),
        ],
        'ausências: criar e listar pelo funcionário; ler, alterar e excluir pelo id',
    );
    $casos++;
    afirmarIgual(
        [['POST', 'OPTIONS'], ['GET', 'HEAD', 'OPTIONS'], ['PUT', 'OPTIONS'], ['GET', 'PUT', 'DELETE', 'HEAD', 'OPTIONS']],
        [
            $router->methodsFor('/auth/login'),
            $router->methodsFor('/auth/me'),
            $router->methodsFor('/auth/senha'),
            $router->methodsFor('/usuarios/2'),
        ],
        'login, sessão, troca de senha e usuários',
    );
    $casos++;
    afirmarIgual([], $router->methodsFor('/nao-existe'), 'caminho inexistente não tem verbos');
    $casos++;
    afirmarIgual([], $router->methodsFor('/funcionarios/abc'), 'id não numérico também não');
    $casos++;

    unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['CONTENT_TYPE']);

    return $casos;
}
