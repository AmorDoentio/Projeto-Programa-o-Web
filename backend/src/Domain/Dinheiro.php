<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Valores em dinheiro: leitura do que chega pela API e formatação em reais.
 * Internamente tudo é centavo inteiro, sem ponto flutuante.
 */
final class Dinheiro
{
    public const MAXIMO_CENTAVOS = 100_000_000;

    /**
     * Aceita número JSON (3500 ou 3500.5) ou texto com ponto decimal
     * ("3500.50"). Converte para centavos sem passar por float quando chega
     * como texto, e confere as casas decimais quando chega como número.
     *
     * $rotulo já vem com o artigo ("O salário", "O salário mínimo") e $campo é
     * o nome do campo no JSON, usado na mensagem de tipo errado.
     *
     * @return array{0: int, 1: string|null} centavos e erro
     */
    public static function lerCentavos(mixed $valor, string $rotulo, string $campo): array
    {
        if ($valor === null || $valor === '') {
            return [0, $rotulo . ' é obrigatório.'];
        }

        if (is_int($valor)) {
            return self::limites($valor * 100, $rotulo);
        }

        if (is_float($valor)) {
            if (!is_finite($valor)) {
                return [0, $rotulo . ' deve ser um número, como 3500.00.'];
            }

            $centavos = (int) round($valor * 100);

            if (abs($valor * 100 - $centavos) > 1e-6) {
                return [0, $rotulo . ' deve ter no máximo duas casas decimais.'];
            }

            return self::limites($centavos, $rotulo);
        }

        if (!is_string($valor)) {
            return [0, sprintf('O campo %s deve ser um número.', $campo)];
        }

        $texto = trim($valor);

        if (preg_match('/^-\d/', $texto) === 1) {
            return [0, $rotulo . ' deve ser maior que zero.'];
        }

        if (preg_match('/^\d+\.\d{3,}$/', $texto) === 1) {
            return [0, $rotulo . ' deve ter no máximo duas casas decimais.'];
        }

        if (preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $texto, $partes) !== 1) {
            return [0, $rotulo . ' deve ser um número, como 3500.00.'];
        }

        $centavos = (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '0', 2, '0');

        return self::limites($centavos, $rotulo);
    }

    /** 450050 → "R$ 4.500,50". */
    public static function formatar(int $centavos): string
    {
        return 'R$ ' . number_format($centavos / 100, 2, ',', '.');
    }

    /**
     * @return array{0: int, 1: string|null}
     */
    private static function limites(int $centavos, string $rotulo): array
    {
        if ($centavos <= 0) {
            return [0, $rotulo . ' deve ser maior que zero.'];
        }

        if ($centavos > self::MAXIMO_CENTAVOS) {
            return [0, $rotulo . ' deve ser de no máximo R$ 1.000.000,00.'];
        }

        return [$centavos, null];
    }
}
