<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Funcionario;

/**
 * Uma página da listagem e o total de registros que atendem ao filtro.
 */
final class Pagina
{
    /**
     * @param Funcionario[] $itens
     */
    public function __construct(
        public readonly array $itens,
        public readonly int $total,
        public readonly int $pagina,
        public readonly int $porPagina,
    ) {
    }

    public function totalPaginas(): int
    {
        return max(1, (int) ceil($this->total / $this->porPagina));
    }
}
