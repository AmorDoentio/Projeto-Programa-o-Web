<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Ausencia;
use App\Repository\Pagina;

/**
 * Contrato JSON de uma ausência. "situacao" (agendada, em_andamento,
 * concluida) é calculada em relação a hoje; não fica guardada.
 */
final class AusenciaPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Ausencia $ausencia, string $hoje): array
    {
        return [
            'id' => $ausencia->id,
            'funcionario' => [
                'id' => $ausencia->funcionarioId,
                'nome' => $ausencia->funcionarioNome,
                'desligado' => $ausencia->funcionarioDesligado,
            ],
            'tipo' => $ausencia->tipo->value,
            'tipo_rotulo' => $ausencia->tipo->rotulo(),
            'data_inicio' => $ausencia->dataInicio,
            'data_fim' => $ausencia->dataFim,
            'dias' => $ausencia->dias(),
            'situacao' => $ausencia->situacaoEm($hoje),
            'observacao' => $ausencia->observacao,
        ];
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public static function pagina(Pagina $pagina, string $hoje): array
    {
        return [
            'data' => array_map(static fn (Ausencia $a): array => self::toArray($a, $hoje), $pagina->itens),
            'meta' => [
                'total' => $pagina->total,
                'pagina' => $pagina->pagina,
                'por_pagina' => $pagina->porPagina,
                'total_paginas' => $pagina->totalPaginas(),
            ],
        ];
    }
}
