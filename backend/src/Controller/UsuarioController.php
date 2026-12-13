<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Acesso;
use App\Domain\Usuario;
use App\Http\Request;
use App\Http\Response;
use App\Http\UsuarioPresenter;
use App\Service\UsuarioService;

/** /usuarios: só o RH. */
final class UsuarioController
{
    public function __construct(
        private readonly UsuarioService $service,
        private readonly Acesso $acesso,
    ) {
        $this->acesso->exigirRh();
    }

    public function index(): Response
    {
        $usuarios = $this->service->listar();

        return Response::json([
            'data' => array_map(static fn (Usuario $u): array => UsuarioPresenter::toArray($u), $usuarios),
            'meta' => ['total' => count($usuarios)],
        ]);
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => UsuarioPresenter::toArray($this->service->buscar($id))]);
    }

    public function store(Request $request): Response
    {
        $usuario = $this->service->criar($request->json());

        return Response::json(
            ['data' => UsuarioPresenter::toArray($usuario)],
            201,
            ['Location' => '/usuarios/' . $usuario->id],
        );
    }

    public function update(Request $request, int $id): Response
    {
        return Response::json([
            'data' => UsuarioPresenter::toArray($this->service->atualizar($id, $request->json(), $this->acesso->usuario)),
        ]);
    }

    public function destroy(int $id): Response
    {
        $this->service->remover($id, $this->acesso->usuario);

        return Response::noContent();
    }
}
