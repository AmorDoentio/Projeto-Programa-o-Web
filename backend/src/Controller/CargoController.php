<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Cargo;
use App\Http\CadastroPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\CargoService;

final class CargoController
{
    public function __construct(private readonly CargoService $service)
    {
    }

    public function index(): Response
    {
        [$cargos, $ativos] = $this->service->listar();

        return Response::json([
            'data' => array_map(
                static fn (Cargo $d): array => CadastroPresenter::cargo($d, $ativos[$d->id] ?? 0),
                $cargos,
            ),
            'meta' => ['total' => count($cargos)],
        ]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => $this->comAtivos($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $cargo = $this->service->criar($request->json());

        return Response::json(
            ['data' => CadastroPresenter::cargo($cargo)],
            201,
            ['Location' => '/cargos/' . $cargo->id],
        );
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json(['data' => $this->comAtivos($this->service->atualizar($id, $request->json()))]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id);

        return Response::noContent();
    }

    /**
     * @return array<string, int|string|null>
     */
    private function comAtivos(Cargo $cargo): array
    {
        return CadastroPresenter::cargo($cargo, $this->service->listar()[1][$cargo->id] ?? 0);
    }
}
