<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Departamento;
use PDO;

final class PdoDepartamentoRepository implements DepartamentoRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todos(): array
    {
        return array_map(
            [$this, 'hidratar'],
            $this->pdo->query('SELECT id, nome, descricao FROM departamentos ORDER BY nome COLLATE NOCASE, id')->fetchAll(),
        );
    }

    public function buscar(int $id): ?Departamento
    {
        return $this->umPor('id = :valor', $id);
    }

    public function buscarPorNome(string $nome): ?Departamento
    {
        return $this->umPor('nome = :valor', $nome);
    }

    public function criar(Departamento $departamento): Departamento
    {
        $this->pdo->prepare('INSERT INTO departamentos (nome, descricao) VALUES (:nome, :descricao)')
            ->execute(['nome' => $departamento->nome, 'descricao' => $departamento->descricao]);

        return $departamento->comId((int) $this->pdo->lastInsertId());
    }

    public function atualizar(Departamento $departamento): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE departamentos
                SET nome = :nome, descricao = :descricao,
                    atualizado_em = strftime('%Y-%m-%dT%H:%M:%SZ', 'now')
              WHERE id = :id",
        );
        $statement->execute(['nome' => $departamento->nome, 'descricao' => $departamento->descricao, 'id' => $departamento->id]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM departamentos WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    public function contarFuncionarios(int $id): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM funcionarios WHERE departamento_id = :id');
        $statement->execute(['id' => $id]);

        return (int) $statement->fetchColumn();
    }

    public function contarAtivos(): array
    {
        $linhas = $this->pdo->query(
            "SELECT departamento_id, COUNT(*) AS total FROM funcionarios
              WHERE situacao <> 'desligado' GROUP BY departamento_id",
        )->fetchAll();

        return array_column(array_map(static fn (array $l): array => [(int) $l['departamento_id'], (int) $l['total']], $linhas), 1, 0);
    }

    private function umPor(string $condicao, int|string $valor): ?Departamento
    {
        $statement = $this->pdo->prepare('SELECT id, nome, descricao FROM departamentos WHERE ' . $condicao);
        $statement->execute(['valor' => $valor]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hidratar($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hidratar(array $row): Departamento
    {
        return new Departamento((int) $row['id'], (string) $row['nome'], (string) $row['descricao']);
    }
}
