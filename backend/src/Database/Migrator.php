<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Aplica as migrações de database/migrations em ordem.
 *
 * Cada arquivo começa com o número da migração (001_..., 002_...). O número da
 * última aplicada fica no PRAGMA user_version do próprio arquivo SQLite, então
 * subir o container de novo não repete nada, e um banco antigo recebe só as
 * migrações que faltam. Cada migração roda numa transação: se falhar no meio,
 * o banco fica como estava.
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

            $this->pdo->beginTransaction();

            try {
                $this->pdo->exec($sql);
                $this->pdo->exec('PRAGMA user_version = ' . $numero);
                $this->pdo->commit();
            } catch (Throwable $erro) {
                $this->pdo->rollBack();

                throw $erro;
            }

            $aplicadas[] = basename($arquivo);
        }

        return $aplicadas;
    }

    public function versaoAtual(): int
    {
        return (int) $this->pdo->query('PRAGMA user_version')->fetchColumn();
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
