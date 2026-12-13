<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Função exercida, com a faixa salarial permitida (em centavos).
 * O salário de todo funcionário ativo ou afastado fica dentro da faixa.
 */
final class Cargo
{
    public function __construct(
        public readonly ?int $id,
        public readonly string $nome,
        public readonly int $salarioMinimoCentavos,
        public readonly int $salarioMaximoCentavos,
    ) {
    }

    public function comId(int $id): self
    {
        return new self($id, $this->nome, $this->salarioMinimoCentavos, $this->salarioMaximoCentavos);
    }

    public function aceitaSalario(int $centavos): bool
    {
        return $centavos >= $this->salarioMinimoCentavos && $centavos <= $this->salarioMaximoCentavos;
    }

    /** "Para o cargo Analista, o salário deve estar entre R$ 3.000,00 e R$ 6.000,00." */
    public function mensagemDeFaixa(): string
    {
        return sprintf(
            'Para o cargo %s, o salário deve estar entre %s e %s.',
            $this->nome,
            Dinheiro::formatar($this->salarioMinimoCentavos),
            Dinheiro::formatar($this->salarioMaximoCentavos),
        );
    }
}
