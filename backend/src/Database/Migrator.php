<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

/**
 * Aplica as migrações de database/migrations em ordem.
 *
 * Cada arquivo começa com o número da migração (001_..., 002_...). Cada uma
 * aplicada fica registrada na tabela "migracoes", então subir o container de
 * novo não repete nada, e um banco antigo recebe só as que faltam.
 *
 * No MariaDB, CREATE TABLE confirma a transação sozinho (commit implícito),
 * então uma migração não pode ser desfeita pela metade: por isso cada arquivo
 * é pequeno, e o registro só é gravado depois do último comando dele.
 *
 * Os comandos são separados por ";" no fim da linha. Para gatilhos (que têm
 * ";" por dentro), o arquivo usa "DELIMITER //" como no cliente de linha de
 * comando do MariaDB.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $diretorio,
    ) {
    }

    /**
     * @return string[] nomes dos arquivos aplicados nesta execução
     */
    public function migrar(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migracoes (
                numero     INT          NOT NULL PRIMARY KEY,
                arquivo    VARCHAR(255) NOT NULL,
                aplicada_em DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci',
        );

        $atual = $this->versaoAtual();
        $aplicadas = [];

        foreach ($this->migracoes() as $numero => $arquivo) {
            if ($numero <= $atual) {
                continue;
            }

            $sql = file_get_contents($arquivo);

            if ($sql === false) {
                throw new RuntimeException('Não foi possível ler a migração ' . $arquivo);
            }

            foreach (self::comandos($sql) as $comando) {
                $this->pdo->exec($comando);
            }

            $this->pdo->prepare('INSERT INTO migracoes (numero, arquivo) VALUES (:numero, :arquivo)')
                ->execute(['numero' => $numero, 'arquivo' => basename($arquivo)]);
            $aplicadas[] = basename($arquivo);
        }

        return $aplicadas;
    }

    public function versaoAtual(): int
    {
        $existe = $this->pdo->query("SHOW TABLES LIKE 'migracoes'")->fetchColumn();

        if ($existe === false) {
            return 0;
        }

        return (int) $this->pdo->query('SELECT COALESCE(MAX(numero), 0) FROM migracoes')->fetchColumn();
    }

    /**
     * Separa um arquivo SQL em comandos, respeitando "DELIMITER xx" e
     * ignorando comentários de linha ("-- ...").
     *
     * @return string[]
     */
    public static function comandos(string $sql): array
    {
        $comandos = [];
        $delimitador = ';';
        $atual = '';

        foreach (preg_split('/\R/', $sql) ?: [] as $linha) {
            $aparada = trim($linha);

            if (preg_match('/^DELIMITER\s+(\S+)$/i', $aparada, $partes) === 1) {
                $delimitador = $partes[1];
                continue;
            }

            if ($aparada === '' || str_starts_with($aparada, '--')) {
                if ($atual !== '') {
                    $atual .= "\n";
                }

                continue;
            }

            $atual .= $linha . "\n";

            if (str_ends_with($aparada, $delimitador)) {
                $comando = trim(substr(rtrim($atual), 0, -strlen($delimitador)));

                if ($comando !== '') {
                    $comandos[] = $comando;
                }

                $atual = '';
            }
        }

        if (trim($atual) !== '') {
            throw new RuntimeException('Comando SQL sem delimitador no fim do arquivo.');
        }

        return $comandos;
    }

    /**
     * @return array<int, string> número da migração => caminho do arquivo
     */
    private function migracoes(): array
    {
        $migracoes = [];

        foreach (glob($this->diretorio . '/*.sql') ?: [] as $arquivo) {
            if (preg_match('/^(\d+)_/', basename($arquivo), $partes) !== 1) {
                continue;
            }

            $numero = (int) $partes[1];

            if (isset($migracoes[$numero])) {
                throw new RuntimeException('Duas migrações com o número ' . $numero);
            }

            $migracoes[$numero] = $arquivo;
        }

        ksort($migracoes);

        return $migracoes;
    }
}
