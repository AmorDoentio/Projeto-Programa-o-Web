<?php

declare(strict_types=1);

namespace App;

use App\Config\Config;
use App\Controller\AusenciaController;
use App\Controller\CargoController;
use App\Controller\DepartamentoController;
use App\Controller\FuncionarioController;
use App\Database\Connection;
use App\Domain\FuncionarioValidator;
use App\Exception\HttpException;
use App\Http\Cors;
use App\Http\ErrorHandler;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repository\PdoAusenciaRepository;
use App\Repository\PdoCargoRepository;
use App\Repository\PdoDepartamentoRepository;
use App\Repository\PdoFuncionarioRepository;
use App\Service\AusenciaService;
use App\Service\CargoService;
use App\Service\DepartamentoService;
use App\Service\FuncionarioService;
use PDO;
use Throwable;

/**
 * Composition root: monta as dependências e orquestra o ciclo
 * requisição → roteamento → resposta.
 * Mapeamento de erros e rotas ficam em ErrorHandler e Routes.
 */
final class Bootstrap
{
    public function __construct(private readonly ErrorHandler $errorHandler = new ErrorHandler())
    {
    }

    public function handle(): Response
    {
        $request = Request::fromGlobals();
        $corsHeaders = (new Cors(Config::corsAllowedOrigins()))->headersFor($request);

        try {
            $response = $request->method() === 'OPTIONS'
                ? $this->opcoes($request)
                : $this->router()->dispatch($request);
        } catch (Throwable $exception) {
            $response = $this->errorHandler->toResponse($exception);
        }

        $response = $this->prefixarLocation($response, $request)->withHeaders($corsHeaders);

        return $request->method() === 'HEAD' ? $response->semCorpo() : $response;
    }

    /**
     * Atrás do proxy do frontend a API é vista em /api: o Location de um 201
     * precisa levar o prefixo ("/api/funcionarios/7"), senão aponta para o próprio
     * frontend. Só aceita prefixo com caracteres de caminho, nada de URL.
     */
    private function prefixarLocation(Response $response, Request $request): Response
    {
        $prefixo = rtrim((string) $request->header('x-forwarded-prefix'), '/');
        $location = $response->headers['Location'] ?? null;

        if ($prefixo === '' || $location === null || preg_match('#^(/[A-Za-z0-9_-]+)+$#', $prefixo) !== 1) {
            return $response;
        }

        $headers = ['Location' => $prefixo . $location] + $response->headers;

        return new Response($response->status, $response->body, $headers, $response->omitirCorpo);
    }

    /**
     * Preflight do navegador: 204 com Allow só para caminhos que existem.
     * Um caminho inexistente responde 404, como qualquer outro verbo.
     */
    private function opcoes(Request $request): Response
    {
        $metodos = $this->router()->methodsFor($request->path());

        if ($metodos === []) {
            throw new HttpException(404, 'route_not_found', 'Rota não encontrada.');
        }

        return Response::noContent()->withHeaders(['Allow' => implode(', ', $metodos)]);
    }

    private function router(): Router
    {
        $router = new Router();

        // As fábricas adiam a criação do controller (e da conexão PDO) até
        // que uma rota dele seja realmente despachada.
        Routes::register(
            $router,
            fn (): FuncionarioController => new FuncionarioController($this->funcionarioService()),
            fn (): DepartamentoController => new DepartamentoController(
                new DepartamentoService(new PdoDepartamentoRepository($this->pdo())),
            ),
            fn (): CargoController => new CargoController(new CargoService(new PdoCargoRepository($this->pdo()))),
            fn (): AusenciaController => $this->ausenciaController(),
        );

        return $router;
    }

    private function funcionarioService(): FuncionarioService
    {
        $pdo = $this->pdo();

        return new FuncionarioService(
            new PdoFuncionarioRepository($pdo),
            new FuncionarioValidator(),
            new PdoDepartamentoRepository($pdo),
            new PdoCargoRepository($pdo),
            new PdoAusenciaRepository($pdo),
        );
    }

    private function ausenciaController(): AusenciaController
    {
        $pdo = $this->pdo();

        return new AusenciaController(
            new AusenciaService(new PdoAusenciaRepository($pdo), new PdoFuncionarioRepository($pdo)),
        );
    }

    private function pdo(): PDO
    {
        return Connection::create(Config::dbPath());
    }
}
