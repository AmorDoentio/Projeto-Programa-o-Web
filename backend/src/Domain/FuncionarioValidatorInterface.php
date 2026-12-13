<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Contrato de validação usado pela camada de serviço.
 * O serviço depende desta abstração, não da implementação concreta (DIP),
 * o que permite substituir as regras em testes.
 */
interface FuncionarioValidatorInterface
{
    /**
     * Campos do cadastro (criar e atualizar).
     *
     * @param array<string, mixed> $dados
     */
    public function validar(array $dados): ValidationResult;

    /**
     * Pedido de desligamento do funcionário informado.
     *
     * @param array<string, mixed> $dados
     */
    public function validarDesligamento(array $dados, Funcionario $funcionario): ValidationResult;
}
