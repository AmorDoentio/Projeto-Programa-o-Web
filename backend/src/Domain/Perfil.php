<?php

declare(strict_types=1);

namespace App\Domain;

enum Perfil: string
{
    case Rh = 'rh';
    case Gestor = 'gestor';
    case Funcionario = 'funcionario';

    public function rotulo(): string
    {
        return match ($this) {
            self::Rh => 'RH',
            self::Gestor => 'Gestor',
            self::Funcionario => 'Funcionário',
        };
    }

    /** Gestor e funcionário precisam de um cadastro de funcionário ligado. */
    public function exigeFuncionario(): bool
    {
        return $this !== self::Rh;
    }
}
