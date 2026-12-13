<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Acesso;
use App\Domain\Ausencia;
use App\Domain\Perfil;
use App\Exception\NotFoundException;
use App\Http\AusenciaPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\AusenciaService;

/**
 * Férias e afastamentos. O que o usuário não pode ver responde 404 (e não
 * 403), para não confirmar que a ausência ou o funcionário existe.
 */
final class AusenciaController
{
    public function __construct(
        private readonly AusenciaService $service,
        private readonly Acesso $acesso,
    ) {
    }

    /** GET /ausencias: todas para o RH; a equipe para o gestor; as próprias para o funcionário. */
    public function index(Request $request): Response
    {
        $usuario = $this->acesso->usuario;
        $pagina = match ($usuario->perfil) {
            Perfil::Rh => $this->service->listar($request->query()),
            Perfil::Gestor => $this->service->listar($request->query(), (int) $usuario->departamentoId),
            Perfil::Funcionario => $this->service->listar($request->query(), null, (int) $usuario->funcionarioId),
        };

        return Response::json(AusenciaPresenter::pagina($pagina, $this->service->hoje()));
    }

    /** GET /funcionarios/{id}/ausencias */
    public function doFuncionario(Request $request, int $funcionarioId): Response
    {
        $funcionario = $this->service->funcionario($funcionarioId);

        if (!$this->acesso->podeVerAusenciasDe($funcionarioId, $funcionario->departamentoId())) {
            throw new NotFoundException('Funcionário não encontrado.');
        }

        return Response::json(AusenciaPresenter::pagina(
            $this->service->listarDoFuncionario($funcionarioId, $request->query()),
            $this->service->hoje(),
        ));
    }

    public function show(int $id): Response
    {
        return Response::json(['data' => AusenciaPresenter::toArray($this->visivel($id), $this->service->hoje())]);
    }

    /** POST /funcionarios/{id}/ausencias */
    public function store(Request $request, int $funcionarioId): Response
    {
        $funcionario = $this->service->funcionario($funcionarioId);
        $this->exigirGestao($funcionarioId, $funcionario->departamentoId());
        $ausencia = $this->service->criar($funcionarioId, $request->json());

        return Response::json(
            ['data' => AusenciaPresenter::toArray($ausencia, $this->service->hoje())],
            201,
            ['Location' => '/ausencias/' . $ausencia->id],
        );
    }

    public function update(Request $request, int $id): Response
    {
        $ausencia = $this->visivel($id);
        $this->exigirGestao($ausencia->funcionarioId, (int) $ausencia->funcionarioDepartamentoId);

        return Response::json([
            'data' => AusenciaPresenter::toArray($this->service->atualizar($id, $request->json()), $this->service->hoje()),
        ]);
    }

    public function destroy(int $id): Response
    {
        $ausencia = $this->visivel($id);
        $this->exigirGestao($ausencia->funcionarioId, (int) $ausencia->funcionarioDepartamentoId);
        $this->service->remover($id);

        return Response::noContent();
    }

    private function visivel(int $id): Ausencia
    {
        $ausencia = $this->service->buscar($id);

        if (!$this->acesso->podeVerAusenciasDe($ausencia->funcionarioId, (int) $ausencia->funcionarioDepartamentoId)) {
            throw new NotFoundException(AusenciaService::MENSAGEM_NAO_ENCONTRADA);
        }

        return $ausencia;
    }

    private function exigirGestao(int $funcionarioId, int $departamentoId): void
    {
        if (!$this->acesso->podeGerenciarAusenciasDe($funcionarioId, $departamentoId)) {
            throw Acesso::negado();
        }
    }
}
