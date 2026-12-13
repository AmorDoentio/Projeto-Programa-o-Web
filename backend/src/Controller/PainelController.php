<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Acesso;
use App\Domain\Ausencia;
use App\Http\AusenciaPresenter;
use App\Http\Response;
use App\Service\PainelService;

/**
 * GET /painel: o resumo da tela inicial, no recorte do perfil (ver
 * PainelService). Nenhum salário nem documento passa por aqui.
 */
final class PainelController
{
    public function __construct(
        private readonly PainelService $service,
        private readonly Acesso $acesso,
    ) {
    }

    public function index(): Response
    {
        $resumo = $this->service->resumo($this->acesso->usuario);
        $hoje = $this->service->hoje();
        $ausencias = static fn (array $lista): array => array_map(
            static fn (Ausencia $a): array => AusenciaPresenter::toArray($a, $hoje),
            $lista,
        );

        return Response::json(['data' => [
            'escopo' => $resumo['escopo'],
            'hoje' => $hoje,
            'departamento' => $resumo['departamento'] === null
                ? null
                : ['id' => $resumo['departamento']->id, 'nome' => $resumo['departamento']->nome],
            'contagens' => $resumo['contagens'],
            'por_departamento' => array_map(
                static fn (array $linha): array => [
                    'id' => $linha['departamento']->id,
                    'nome' => $linha['departamento']->nome,
                    'ativos' => $linha['ativos'],
                ],
                $resumo['por_departamento'],
            ),
            'ausentes_hoje' => $ausencias($resumo['ausentes_hoje']),
            'proximas_ausencias' => $ausencias($resumo['proximas_ausencias']),
        ]]);
    }
}
