<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Cargo;
use PDO;

final class PdoCargoRepository implements CargoRepository
{
    private const COLUNAS = 'id, nome, salario_minimo_centavos, salario_maximo_centavos';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todos(): array
    {
        return array_map(
            [$this, 'hidratar'],
            $this->pdo->query('SELECT ' . self::COLUNAS . ' FROM cargos ORDER BY nome COLLATE NOCASE, id')->fetchAll(),
        );
    }

    public function buscar(int $id): ?Cargo
    {
        return $this->umPor('id = :valor', $id);
    }

    public function buscarPorNome(string $nome): ?Cargo
    {
        return $this->umPor('nome = :valor', $nome);
    }

    public function criar(Cargo $cargo): Cargo
    {
        $this->pdo->prepare(
            'INSERT INTO cargos (nome, salario_minimo_centavos, salario_maximo_centavos) VALUES (:nome, :minimo, :maximo)',
        )->execute($this->parametros($cargo));

        return $cargo->comId((int) $this->pdo->lastInsertId());
    }

    public function atualizar(Cargo $cargo): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE cargos
                SET nome = :nome, salario_minimo_centavos = :minimo, salario_maximo_centavos = :maximo,
                    atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now')
              WHERE id = :id",
        );
        $statement->execute($this->parametros($cargo) + ['id' => $cargo->id]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM cargos WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    public function contarFuncionarios(int $id): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM funcionarios WHERE cargo_id = :id');
        $statement->execute(['id' => $id]);

        return (int) $statement->fetchColumn();
    }

    public function contarAtivos(): array
    {
        $linhas = $this->pdo->query(
            "SELECT cargo_id, COUNT(*) AS total FROM funcionarios
              WHERE situacao <> 'desligado' GROUP BY cargo_id",
        )->fetchAll();

        return array_column(array_map(static fn (array $l): array => [(int) $l['cargo_id'], (int) $l['total']], $linhas), 1, 0);
    }

    public function contarForaDaFaixa(int $id, int $minimoCentavos, int $maximoCentavos): int
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM funcionarios
              WHERE cargo_id = :id AND situacao <> 'desligado'
                AND (salario_centavos < :minimo OR salario_centavos > :maximo)",
        );
        $statement->execute(['id' => $id, 'minimo' => $minimoCentavos, 'maximo' => $maximoCentavos]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return array<string, int|string>
     */
    private function parametros(Cargo $cargo): array
    {
        return [
            'nome' => $cargo->nome,
            'minimo' => $cargo->salarioMinimoCentavos,
            'maximo' => $cargo->salarioMaximoCentavos,
        ];
    }

    private function umPor(string $condicao, int|string $valor): ?Cargo
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUNAS . ' FROM cargos WHERE ' . $condicao);
        $statement->execute(['valor' => $valor]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hidratar($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hidratar(array $row): Cargo
    {
        return new Cargo(
            (int) $row['id'],
            (string) $row['nome'],
            (int) $row['salario_minimo_centavos'],
            (int) $row['salario_maximo_centavos'],
        );
    }
}
