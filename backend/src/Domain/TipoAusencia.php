<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Tipos de ausência. Férias têm limite de 30 dias por período; os
 * afastamentos (licenças e outros) podem durar até um ano por registro.
 */
enum TipoAusencia: string
{
    case Ferias = 'ferias';
    case LicencaMedica = 'licenca_medica';
    case LicencaMaternidade = 'licenca_maternidade';
    case LicencaPaternidade = 'licenca_paternidade';
    case Outro = 'outro';

    public const FERIAS_MAXIMO_DIAS = 30;
    public const AFASTAMENTO_MAXIMO_DIAS = 365;

    public function rotulo(): string
    {
        return match ($this) {
            self::Ferias => 'Férias',
            self::LicencaMedica => 'Licença médica',
            self::LicencaMaternidade => 'Licença-maternidade',
            self::LicencaPaternidade => 'Licença-paternidade',
            self::Outro => 'Outro afastamento',
        };
    }

    public function maximoDias(): int
    {
        return $this === self::Ferias ? self::FERIAS_MAXIMO_DIAS : self::AFASTAMENTO_MAXIMO_DIAS;
    }

    /** Lista para mensagens: "ferias", "licenca_medica", ... */
    public static function valores(): string
    {
        return '"' . implode('", "', array_map(static fn (self $t): string => $t->value, self::cases())) . '"';
    }
}
