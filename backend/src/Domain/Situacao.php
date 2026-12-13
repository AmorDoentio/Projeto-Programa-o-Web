<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Situação do vínculo do funcionário com a empresa.
 * "desligado" só é alcançado pelo desligamento, que registra a data.
 */
enum Situacao: string
{
    case Ativo = 'ativo';
    case Afastado = 'afastado';
    case Desligado = 'desligado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Ativo => 'Ativo',
            self::Afastado => 'Afastado',
            self::Desligado => 'Desligado',
        };
    }
}
