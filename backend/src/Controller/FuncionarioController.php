<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Acesso;
use App\Domain\Funcionario;
use App\Exception\NotFoundException;
use App\Http\FuncionarioPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Service\FuncionarioService;

/**
 * Camada HTTP: traduz requisição em chamadas de serviço
 * e serviço em resposta JSON. As permissões vêm de Acesso: só o RH altera;
 * cada item da lista sai na visão que o usuário pode ver.
 */
final class FuncionarioController
{
    public function __construct(
        private readonly FuncionarioService $service,
        private readonly Acesso $acesso,
    ) {
    }

    public function index(Request $request): Response
    {
        $pagina = $this->service->listar($request->query(), !$this->acesso->rh());

        return Response::json(FuncionarioPresenter::pagina(
            $pagina,
            $this->service->rotulos(),
            $this->service->ausenciasEmAndamento($pagina->itens),
            fn (Funcionario $f): string => $this->visao($f),
        ));
    }

    public function show(int $id): Response
    {
        $funcionario = $this->service->buscar($id);
        $visao = $this->visao($funcionario);

        // Desligado é histórico do RH: para os outros, é como se não existisse.
        if ($funcionario->desligado() && $visao !== Acesso::COMPLETA) {
            throw new NotFoundException(FuncionarioService::MENSAGEM_NAO_ENCONTRADO);
        }

        return Response::json(['data' => FuncionarioPresenter::toArray(
            $funcionario,
            $this->service->rotulos(),
            $this->service->ausenciasEmAndamento([$funcionario])[$id] ?? null,
            $visao,
        )]);
    }

    public function store(Request $request): Response
    {
        $this->acesso->exigirRh();
        $funcionario = $this->service->criar($request->json());

        return Response::json(
            ['data' => FuncionarioPresenter::toArray($funcionario, $this->service->rotulos())],
            201,
            ['Location' => '/funcionarios/' . $funcionario->id()],
        );
    }

    public function update(Request $request, int $id): Response
    {
        $this->acesso->exigirRh();

        return Response::json([
            'data' => FuncionarioPresenter::toArray($this->service->atualizar($id, $request->json()), $this->service->rotulos()),
        ]);
    }

    public function desligar(Request $request, int $id): Response
    {
        $this->acesso->exigirRh();

        return Response::json([
            'data' => FuncionarioPresenter::toArray($this->service->desligar($id, $request->json()), $this->service->rotulos()),
        ]);
    }

    public function destroy(int $id): Response
    {
        $this->acesso->exigirRh();
        $this->service->remover($id);

        return Response::noContent();
    }

    private function visao(Funcionario $funcionario): string
    {
        return $this->acesso->visaoDoFuncionario((int) $funcionario->id(), $funcionario->departamentoId());
    }
}
