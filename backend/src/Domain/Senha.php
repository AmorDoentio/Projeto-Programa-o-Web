<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Regra de senha e hash. Bcrypt (PASSWORD_DEFAULT) só usa os primeiros 72
 * bytes: uma senha maior seria aceita, mas o final não contaria. Por isso o
 * limite.
 */
final class Senha
{
    public const MINIMO = 8;
    public const MAXIMO_BYTES = 72;

    /** $rotulo com o artigo: "A senha", "A nova senha". */
    public static function erro(mixed $senha, string $rotulo = 'A senha'): ?string
    {
        if ($senha === null || $senha === '') {
            return $rotulo . ' é obrigatória.';
        }

        if (!is_string($senha)) {
            return $rotulo . ' deve ser um texto.';
        }

        if (mb_strlen($senha) < self::MINIMO) {
            return sprintf('%s deve ter pelo menos %d caracteres.', $rotulo, self::MINIMO);
        }

        if (strlen($senha) > self::MAXIMO_BYTES) {
            return sprintf('%s deve ter no máximo %d bytes.', $rotulo, self::MAXIMO_BYTES);
        }

        if (preg_match('/\p{L}/u', $senha) !== 1 || preg_match('/\d/', $senha) !== 1) {
            return $rotulo . ' deve ter letras e números.';
        }

        return null;
    }

    public static function hash(string $senha): string
    {
        return password_hash($senha, PASSWORD_DEFAULT);
    }

    public static function confere(string $senha, string $hash): bool
    {
        return password_verify($senha, $hash);
    }
}
