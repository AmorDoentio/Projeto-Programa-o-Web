<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Departamento;

interface DepartamentoRepository
{
    /**
     * @return Departamento[] ordenados por nome, sem diferenciar maiúsculas
     */
    public function todos(): array;

    public function buscar(int $id): ?Departamento;

    /** Comparação sem diferenciar maiúsculas. */
    public function buscarPorNome(string $nome): ?Departamento;

    public function criar(Departamento $departamento): Departamento;

    public function atualizar(Departamento $departamento): bool;

    public function remover(int $id): bool;

    /** Funcionários vinculados, inclusive desligados (histórico). */
    public function contarFuncionarios(int $id): int;

    /**
     * Funcionários ativos ou afastados por departamento.
     *
     * @return array<int, int> id do departamento => quantidade
     */
    public function contarAtivos(): array;
}
