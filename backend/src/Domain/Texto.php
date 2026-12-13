<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Normalização de texto compartilhada pela validação e pela busca.
 */
final class Texto
{
    /**
     * Composição Unicode NFC: "e" + acento combinante vira "é". Sem isso, o
     * mesmo nome digitado no macOS (NFD) e no Windows (NFC) ficaria diferente
     * e teria tamanho diferente. A extensão intl é opcional: sem ela, o padrão
     * de nome também aceita as marcas combinantes (\p{M}).
     */
    public static function nfc(string $valor): string
    {
        if (!class_exists(\Normalizer::class)) {
            return $valor;
        }

        $normalizado = \Normalizer::normalize($valor, \Normalizer::FORM_C);

        return is_string($normalizado) ? $normalizado : $valor;
    }

    public static function normalizarEspacos(string $valor): string
    {
        return trim(preg_replace('/\s+/u', ' ', $valor) ?? $valor);
    }

    /**
     * Tamanho em caracteres visíveis: o acento combinante não conta como
     * letra extra. Assim "José" tem 4 caracteres em NFC e em NFD, com ou sem
     * a extensão intl, e o limite bate com o do navegador.
     */
    public static function tamanho(string $valor): int
    {
        return mb_strlen(preg_replace('/\p{M}/u', '', $valor) ?? $valor);
    }

    /**
     * Chave de busca: minúsculas e sem acentos ("José" → "jose"). O LIKE do
     * SQLite só ignora a caixa de letras ASCII, então a comparação é feita
     * sobre esta chave, guardada numa coluna própria.
     */
    public static function chaveDeBusca(string $valor): string
    {
        $decomposto = class_exists(\Normalizer::class)
            ? (\Normalizer::normalize($valor, \Normalizer::FORM_D) ?: $valor)
            : $valor;

        $semAcento = preg_replace('/\p{M}/u', '', $decomposto) ?? $decomposto;

        // Sem a extensão intl, "é" composto continua composto: troca à mão os
        // acentos do português.
        $semAcento = strtr($semAcento, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o',
            'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
            'Ç' => 'c', 'Ñ' => 'n',
        ]);

        return mb_strtolower(self::normalizarEspacos($semAcento));
    }
}
