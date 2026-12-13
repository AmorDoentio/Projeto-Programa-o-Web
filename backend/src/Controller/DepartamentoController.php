<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Departamento;
use App\Domain\Acesso;
use App\Http\CadastroPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\DepartamentoService;

final class DepartamentoController
{
    public function __construct(
        private readonly DepartamentoService $service,
        private readonly Acesso $acesso,
    ) {
    }

    public function index(): Response
    {
        [$departamentos, $ativos] = $this->service->listar();

        return Response::json([
            'data' => array_map(
                static fn (Departamento $d): array => CadastroPresenter::departamento($d, $ativos[$d->id] ?? 0),
                $departamentos,
            ),
            'meta' => ['total' => count($departamentos)],
        ]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => $this->comAtivos($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $this->acesso->exigirRh();
        $departamento = $this->service->criar($request->json());

        return Response::json(
            ['data' => CadastroPresenter::departamento($departamento)],
            201,
            ['Location' => '/departamentos/' . $departamento->id],
        );
    }

    public function update(Request $request, int $id): Response
    {
        $this->acesso->exigirRh();
        return Response::json(['data' => $this->comAtivos($this->service->atualizar($id, $request->json()))]);
    }

    public function destroy(int $id): Response
    {
        $this->acesso->exigirRh();
        $this->service->remover($id);

        return Response::noContent();
    }

    /**
     * @return array<string, int|string|null>
     */
    private function comAtivos(Departamento $departamento): array
    {
        return CadastroPresenter::departamento($departamento, $this->service->listar()[1][$departamento->id] ?? 0);
    }
}
