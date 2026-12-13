<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Ausencia;

interface AusenciaRepository
{
    /** Mais recentes primeiro (início decrescente). */
    public function listar(FiltroAusencias $filtro): Pagina;

    public function buscar(int $id): ?Ausencia;

    public function criar(Ausencia $ausencia): Ausencia;

    /** false se a ausência não existe mais. */
    public function atualizar(Ausencia $ausencia): bool;

    public function remover(int $id): bool;

    /** Primeira ausência do funcionário que se sobrepõe ao período, ignorando $ignorarId. */
    public function sobreposta(int $funcionarioId, string $inicio, string $fim, ?int $ignorarId = null): ?Ausencia;

    /** A que começa primeiro (para conferir a data de admissão). */
    public function primeira(int $funcionarioId): ?Ausencia;

    /** A que termina por último (para conferir a data de desligamento). */
    public function ultima(int $funcionarioId): ?Ausencia;

    /**
     * Ausência em andamento em $hoje, por funcionário.
     *
     * @param int[] $funcionarioIds
     * @return array<int, Ausencia>
     */
    public function emAndamento(array $funcionarioIds, string $hoje): array;
}
