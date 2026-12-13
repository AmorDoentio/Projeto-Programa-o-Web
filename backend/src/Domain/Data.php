<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * Datas de calendário no formato ISO (AAAA-MM-DD), o mesmo do <input type="date">.
 */
final class Data
{
    /**
     * Lê uma data estrita: "2024-02-30" e "2024-2-3" são recusadas, em vez de
     * virarem outra data em silêncio como o DateTime faria.
     */
    public static function ler(string $valor): ?DateTimeImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $partes) !== 1) {
            return null;
        }

        if (!checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
            return null;
        }

        return new DateTimeImmutable($valor . ' 00:00:00');
    }

    /** Anos completos entre as duas datas (idade). */
    public static function anosEntre(DateTimeImmutable $inicio, DateTimeImmutable $fim): int
    {
        return $inicio->diff($fim)->invert === 1 ? 0 : $inicio->diff($fim)->y;
    }
}
