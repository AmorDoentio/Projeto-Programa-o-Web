<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Pedido bem formado que contraria o estado atual do recurso, como alterar um
 * funcionário já desligado. Vira 409 no ErrorHandler; o código vai no JSON.
 */
final class ConflitoException extends RuntimeException
{
    public function __construct(private readonly string $codigo, string $mensagem)
    {
        parent::__construct($mensagem);
    }

    public function codigo(): string
    {
        return $this->codigo;
    }
}
