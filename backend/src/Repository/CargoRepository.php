<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Cargo;

interface CargoRepository
{
    /**
     * @return Cargo[] ordenados por nome, sem diferenciar maiúsculas
     */
    public function todos(): array;

    public function buscar(int $id): ?Cargo;

    /** Comparação sem diferenciar maiúsculas. */
    public function buscarPorNome(string $nome): ?Cargo;

    public function criar(Cargo $cargo): Cargo;

    public function atualizar(Cargo $cargo): bool;

    public function remover(int $id): bool;

    /** Funcionários vinculados, inclusive desligados (histórico). */
    public function contarFuncionarios(int $id): int;

    /**
     * Funcionários ativos ou afastados por cargo.
     *
     * @return array<int, int> id do cargo => quantidade
     */
    public function contarAtivos(): array;

    /** Ativos ou afastados do cargo cujo salário fica fora da faixa informada. */
    public function contarForaDaFaixa(int $id, int $minimoCentavos, int $maximoCentavos): int;
}
