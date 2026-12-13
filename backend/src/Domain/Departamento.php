<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Setor da empresa (RH, Financeiro, TI...). Todo funcionário pertence a um.
 */
final class Departamento
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $nome,
        public readonly string $descricao = '',
    ) {
    }

    public function comId(int $id): self
    {
        return new self($id, $this->nome, $this->descricao);
    }
}
