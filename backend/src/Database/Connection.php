<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\Config;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Conexão PDO com o MariaDB (ou MySQL).
 *
 * - utf8mb4: acentos e qualquer caractere Unicode;
 * - exceções em todo erro de SQL;
 * - prepares reais no servidor (nada de emulação), e números voltam como
 *   números, não como texto;
 * - modo estrito: valor inválido é erro, nunca truncado em silêncio.
 */
final class Connection
{
    /**
     * @param array{host: string, porta: int, banco: string, usuario: string, senha: string}|null $config
     */
    public static function create(?array $config = null): PDO
    {
        $config ??= Config::banco();
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['host'], $config['porta'], $config['banco']);

        $pdo = new PDO($dsn, $config['usuario'], $config['senha'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            // rowCount() do UPDATE conta as linhas encontradas, não só as que
            // mudaram: salvar sem alterar nada não pode virar "não encontrado".
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
        ]);

        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        $pdo->exec("SET SESSION time_zone = '+00:00'");

        return $pdo;
    }

    /**
     * Espera o servidor aceitar conexões: na subida do Docker o banco pode
     * levar alguns segundos a mais que a API.
     */
    public static function aguardar(int $tentativas = 30, int $intervaloMs = 1000, ?array $config = null): PDO
    {
        $ultimo = null;

        for ($i = 1; $i <= $tentativas; $i++) {
            try {
                return self::create($config);
            } catch (PDOException $erro) {
                $ultimo = $erro;
                usleep($intervaloMs * 1000);
            }
        }

        throw new RuntimeException('O banco de dados não respondeu: ' . $ultimo?->getMessage(), 0, $ultimo);
    }
}
