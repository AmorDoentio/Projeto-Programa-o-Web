<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Cpf;
use App\Domain\Funcionario;
use App\Domain\Situacao;
use App\Domain\Texto;
use PDO;

final class PdoFuncionarioRepository implements FuncionarioRepository
{
    private const COLUNAS = 'id, nome, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id, salario_centavos,'
        . ' data_admissao, situacao, data_desligamento';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function listar(FiltroFuncionarios $filtro): Pagina
    {
        [$where, $parametros] = $this->condicoes($filtro);

        $contagem = $this->pdo->prepare('SELECT COUNT(*) FROM funcionarios' . $where);
        $contagem->execute($parametros);
        $total = (int) $contagem->fetchColumn();

        $consulta = $this->pdo->prepare(
            'SELECT ' . self::COLUNAS . ' FROM funcionarios' . $where
            . ' ORDER BY nome_busca, id LIMIT :limite OFFSET :deslocamento',
        );

        foreach ($parametros as $nome => $valor) {
            $consulta->bindValue($nome, $valor);
        }

        $consulta->bindValue('limite', $filtro->porPagina, PDO::PARAM_INT);
        $consulta->bindValue('deslocamento', $filtro->deslocamento(), PDO::PARAM_INT);
        $consulta->execute();

        return new Pagina(
            array_map([$this, 'hidratar'], $consulta->fetchAll()),
            $total,
            $filtro->pagina,
            $filtro->porPagina,
        );
    }

    public function buscar(int $id): ?Funcionario
    {
        return $this->umPor('id = :valor', $id);
    }

    public function buscarPorCpf(string $cpf): ?Funcionario
    {
        return $this->umPor('cpf = :valor', $cpf);
    }

    public function buscarPorEmail(string $email): ?Funcionario
    {
        // A coluna usa utf8mb4_unicode_ci: a comparação ignora maiúsculas.
        return $this->umPor('email = :valor', $email);
    }

    public function criar(Funcionario $funcionario): Funcionario
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO funcionarios
                (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id,
                 salario_centavos, data_admissao, situacao, data_desligamento)
             VALUES
                (:nome, :nome_busca, :cpf, :rg, :data_nascimento, :email, :telefone, :departamento_id, :cargo_id,
                 :salario_centavos,
                 :data_admissao, :situacao, :data_desligamento)',
        );

        $statement->execute($this->parametros($funcionario));

        return $funcionario->comId((int) $this->pdo->lastInsertId());
    }

    public function atualizar(Funcionario $funcionario): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE funcionarios
                SET nome = :nome,
                    nome_busca = :nome_busca,
                    cpf = :cpf,
                    rg = :rg,
                    data_nascimento = :data_nascimento,
                    email = :email,
                    telefone = :telefone,
                    departamento_id = :departamento_id,
                    cargo_id = :cargo_id,
                    salario_centavos = :salario_centavos,
                    data_admissao = :data_admissao,
                    situacao = :situacao,
                    data_desligamento = :data_desligamento,
                    atualizado_em = CURRENT_TIMESTAMP
              WHERE id = :id',
        );

        $statement->execute($this->parametros($funcionario) + ['id' => $funcionario->id()]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM funcionarios WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    /**
     * @return array{0: string, 1: array<string, int|string>}
     */
    private function condicoes(FiltroFuncionarios $filtro): array
    {
        $condicoes = [];
        $parametros = [];

        if ($filtro->semResultado()) {
            $condicoes[] = '0';
        }

        if ($filtro->restrito) {
            $condicoes[] = "situacao <> 'desligado'";
        }

        if ($filtro->buscaPorNome() !== '') {
            $condicoes[] = "nome_busca LIKE :nome ESCAPE '!'";
            $parametros['nome'] = '%' . $this->escaparLike($filtro->buscaPorNome()) . '%';
        } elseif ($filtro->buscaPorCpf() !== '') {
            $condicoes[] = 'cpf LIKE :cpf';
            $parametros['cpf'] = '%' . $filtro->buscaPorCpf() . '%';
        }

        if ($filtro->departamentoId !== null) {
            $condicoes[] = 'departamento_id = :departamento_id';
            $parametros['departamento_id'] = $filtro->departamentoId;
        }

        if ($filtro->cargoId !== null) {
            $condicoes[] = 'cargo_id = :cargo_id';
            $parametros['cargo_id'] = $filtro->cargoId;
        }

        if ($filtro->situacao !== null) {
            $condicoes[] = 'situacao = :situacao';
            $parametros['situacao'] = $filtro->situacao->value;
        }

        return [$condicoes === [] ? '' : ' WHERE ' . implode(' AND ', $condicoes), $parametros];
    }

    /**
     * "%" e "_" digitados na busca são texto, não curingas do LIKE. O escape
     * é "!" (e não a barra invertida, que o MariaDB também trata dentro de
     * textos) para a regra não depender do sql_mode.
     */
    private function escaparLike(string $valor): string
    {
        return strtr($valor, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    private function umPor(string $condicao, int|string $valor): ?Funcionario
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUNAS . ' FROM funcionarios WHERE ' . $condicao);
        $statement->execute(['valor' => $valor]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hidratar($row);
    }

    /**
     * @return array<string, int|string|null>
     */
    private function parametros(Funcionario $funcionario): array
    {
        return [
            'nome' => $funcionario->nome(),
            'nome_busca' => Texto::chaveDeBusca($funcionario->nome()),
            'cpf' => $funcionario->cpf()->digitos(),
            'rg' => $funcionario->rg(),
            'data_nascimento' => $funcionario->dataNascimento(),
            'email' => $funcionario->email(),
            'telefone' => $funcionario->telefone(),
            'departamento_id' => $funcionario->departamentoId(),
            'cargo_id' => $funcionario->cargoId(),
            'salario_centavos' => $funcionario->salarioCentavos(),
            'data_admissao' => $funcionario->dataAdmissao(),
            'situacao' => $funcionario->situacao()->value,
            'data_desligamento' => $funcionario->dataDesligamento(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hidratar(array $row): Funcionario
    {
        return new Funcionario(
            (int) $row['id'],
            (string) $row['nome'],
            new Cpf((string) $row['cpf']),
            (string) $row['rg'],
            (string) $row['data_nascimento'],
            (string) $row['email'],
            (string) $row['telefone'],
            (int) $row['departamento_id'],
            (int) $row['cargo_id'],
            (int) $row['salario_centavos'],
            (string) $row['data_admissao'],
            Situacao::from((string) $row['situacao']),
            $row['data_desligamento'] === null ? null : (string) $row['data_desligamento'],
        );
    }
}
