<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\AusenciaPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\AusenciaService;

final class AusenciaController
{
    public function __construct(private readonly AusenciaService $service)
    {
    }

    /** GET /ausencias (todas, com filtros). */
    public function index(Request $request): Response
    {
        return Response::json(AusenciaPresenter::pagina($this->service->listar($request->query()), $this->service->hoje()));
    }

    /** GET /funcionarios/{id}/ausencias: as do funcionário, mais recentes primeiro. */
    public function doFuncionario(Request $request, int $funcionarioId): Response
    {
        return Response::json(AusenciaPresenter::pagina(
            $this->service->listarDoFuncionario($funcionarioId, $request->query()),
            $this->service->hoje(),
        ));
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => AusenciaPresenter::toArray($this->service->buscar($id), $this->service->hoje())]);
    }

    /** POST /funcionarios/{id}/ausencias */
    public function store(Request $request, int $funcionarioId): Response
    {
        $ausencia = $this->service->criar($funcionarioId, $request->json());

        return Response::json(
            ['data' => AusenciaPresenter::toArray($ausencia, $this->service->hoje())],
            201,
            ['Location' => '/ausencias/' . $ausencia->id],
        );
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json([
            'data' => AusenciaPresenter::toArray($this->service->atualizar($id, $request->json()), $this->service->hoje()),
        ]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id);

        return Response::noContent();
    }
}
