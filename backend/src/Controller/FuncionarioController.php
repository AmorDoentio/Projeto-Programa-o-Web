<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\FuncionarioPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\FuncionarioService;

/**
 * Camada HTTP: traduz requisição em chamadas de serviço
 * e serviço em resposta JSON.
 */
final class FuncionarioController
{
    public function __construct(private readonly FuncionarioService $service)
    {
    }

    public function index(Request $request): Response
    {
        $pagina = $this->service->listar($request->query());

        return Response::json(FuncionarioPresenter::pagina(
            $pagina,
            $this->service->rotulos(),
            $this->service->ausenciasEmAndamento($pagina->itens),
        ));
    }

    public function show(int $id): Response
    {
        $funcionario = $this->service->buscar($id);

        return Response::json(['data' => FuncionarioPresenter::toArray(
            $funcionario,
            $this->service->rotulos(),
            $this->service->ausenciasEmAndamento([$funcionario])[$id] ?? null,
        )]);
    }

    public function store(Request $request): Response
    {
        $funcionario = $this->service->criar($request->json());

        return Response::json(
            ['data' => FuncionarioPresenter::toArray($funcionario, $this->service->rotulos())],
            201,
            ['Location' => '/funcionarios/' . $funcionario->id()],
        );
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json([
            'data' => FuncionarioPresenter::toArray($this->service->atualizar($id, $request->json()), $this->service->rotulos()),
        ]);
    }

    public function desligar(Request $request, int $id): Response
    {
        return Response::json([
            'data' => FuncionarioPresenter::toArray($this->service->desligar($id, $request->json()), $this->service->rotulos()),
        ]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id);

        return Response::noContent();
    }
}
