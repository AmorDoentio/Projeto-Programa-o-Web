<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Ausencia;
use App\Domain\TipoAusencia;
use PDO;

final class PdoAusenciaRepository implements AusenciaRepository
{
    private const SELECT = "SELECT a.id, a.funcionario_id, a.tipo, a.data_inicio, a.data_fim, a.observacao,
                                   f.nome AS funcionario_nome, f.situacao = 'desligado' AS funcionario_desligado,
                                   f.departamento_id AS funcionario_departamento_id
                              FROM ausencias a
                              JOIN funcionarios f ON f.id = a.funcionario_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function listar(FiltroAusencias $filtro): Pagina
    {
        $condicoes = [];
        $parametros = [];

        if ($filtro->funcionarioId !== null) {
            $condicoes[] = 'a.funcionario_id = :funcionario';
            $parametros['funcionario'] = $filtro->funcionarioId;
        }

        if ($filtro->departamentoId !== null) {
            $condicoes[] = 'f.departamento_id = :departamento';
            $parametros['departamento'] = $filtro->departamentoId;
        }

        if ($filtro->tipo !== null) {
            $condicoes[] = 'a.tipo = :tipo';
            $parametros['tipo'] = $filtro->tipo->value;
        }

        // Com prepares reais no MariaDB, cada marcador nomeado aparece uma
        // vez só na consulta: por isso :hoje e :hoje_fim.
        $porSituacao = [
            'agendada' => 'a.data_inicio > :hoje',
            'em_andamento' => 'a.data_inicio <= :hoje AND a.data_fim >= :hoje_fim',
            'concluida' => 'a.data_fim < :hoje',
            'atuais' => 'a.data_fim >= :hoje',
        ];

        if ($filtro->situacao !== null) {
            $condicoes[] = $porSituacao[$filtro->situacao];
            $parametros['hoje'] = $filtro->hoje;

            if ($filtro->situacao === 'em_andamento') {
                $parametros['hoje_fim'] = $filtro->hoje;
            }
        }

        $where = $condicoes === [] ? '' : ' WHERE ' . implode(' AND ', $condicoes);

        $contagem = $this->pdo->prepare(
            'SELECT COUNT(*) FROM ausencias a JOIN funcionarios f ON f.id = a.funcionario_id' . $where,
        );
        $contagem->execute($parametros);

        // "Atuais" em ordem cronológica (a próxima primeiro); o resto, mais recentes primeiro.
        $ordem = $filtro->situacao === 'atuais' || $filtro->situacao === 'agendada'
            ? 'a.data_inicio, a.id'
            : 'a.data_inicio DESC, a.id DESC';

        $consulta = $this->pdo->prepare(self::SELECT . $where . " ORDER BY $ordem LIMIT :limite OFFSET :deslocamento");

        foreach ($parametros as $nome => $valor) {
            $consulta->bindValue($nome, $valor);
        }

        $consulta->bindValue('limite', $filtro->porPagina, PDO::PARAM_INT);
        $consulta->bindValue('deslocamento', $filtro->deslocamento(), PDO::PARAM_INT);
        $consulta->execute();

        return new Pagina(
            array_map([$this, 'hidratar'], $consulta->fetchAll()),
            (int) $contagem->fetchColumn(),
            $filtro->pagina,
            $filtro->porPagina,
        );
    }

    public function buscar(int $id): ?Ausencia
    {
        return $this->uma(' WHERE a.id = :id', ['id' => $id]);
    }

    public function criar(Ausencia $ausencia): Ausencia
    {
        $this->pdo->prepare(
            'INSERT INTO ausencias (funcionario_id, tipo, data_inicio, data_fim, observacao)
             VALUES (:funcionario, :tipo, :inicio, :fim, :observacao)',
        )->execute([
            'funcionario' => $ausencia->funcionarioId,
            'tipo' => $ausencia->tipo->value,
            'inicio' => $ausencia->dataInicio,
            'fim' => $ausencia->dataFim,
            'observacao' => $ausencia->observacao,
        ]);

        return $this->buscar((int) $this->pdo->lastInsertId()) ?? $ausencia;
    }

    public function atualizar(Ausencia $ausencia): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE ausencias
                SET tipo = :tipo, data_inicio = :inicio, data_fim = :fim, observacao = :observacao,
                    atualizado_em = CURRENT_TIMESTAMP
              WHERE id = :id",
        );
        $statement->execute([
            'tipo' => $ausencia->tipo->value,
            'inicio' => $ausencia->dataInicio,
            'fim' => $ausencia->dataFim,
            'observacao' => $ausencia->observacao,
            'id' => $ausencia->id,
        ]);

        return $statement->rowCount() > 0;
    }

    public function remover(int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM ausencias WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->rowCount() > 0;
    }

    public function sobreposta(int $funcionarioId, string $inicio, string $fim, ?int $ignorarId = null): ?Ausencia
    {
        return $this->uma(
            ' WHERE a.funcionario_id = :funcionario AND a.id <> :ignorar
                AND a.data_inicio <= :fim AND :inicio <= a.data_fim
              ORDER BY a.data_inicio',
            ['funcionario' => $funcionarioId, 'ignorar' => $ignorarId ?? 0, 'inicio' => $inicio, 'fim' => $fim],
        );
    }

    public function primeira(int $funcionarioId): ?Ausencia
    {
        return $this->uma(' WHERE a.funcionario_id = :funcionario ORDER BY a.data_inicio', ['funcionario' => $funcionarioId]);
    }

    public function ultima(int $funcionarioId): ?Ausencia
    {
        return $this->uma(' WHERE a.funcionario_id = :funcionario ORDER BY a.data_fim DESC', ['funcionario' => $funcionarioId]);
    }

    public function emAndamento(array $funcionarioIds, string $hoje): array
    {
        $ids = array_values(array_filter(array_map('intval', $funcionarioIds), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        $marcadores = implode(', ', array_fill(0, count($ids), '?'));
        $consulta = $this->pdo->prepare(
            self::SELECT . " WHERE a.funcionario_id IN ($marcadores) AND a.data_inicio <= ? AND a.data_fim >= ?",
        );
        $consulta->execute([...$ids, $hoje, $hoje]);

        $porFuncionario = [];

        foreach ($consulta->fetchAll() as $linha) {
            $ausencia = $this->hidratar($linha);
            $porFuncionario[$ausencia->funcionarioId] = $ausencia;
        }

        return $porFuncionario;
    }

    /**
     * @param array<string, mixed> $parametros
     */
    private function uma(string $resto, array $parametros): ?Ausencia
    {
        $consulta = $this->pdo->prepare(self::SELECT . $resto . ' LIMIT 1');
        $consulta->execute($parametros);
        $linha = $consulta->fetch();

        return $linha === false ? null : $this->hidratar($linha);
    }

    /**
     * @param array<string, mixed> $linha
     */
    private function hidratar(array $linha): Ausencia
    {
        return new Ausencia(
            (int) $linha['id'],
            (int) $linha['funcionario_id'],
            TipoAusencia::from((string) $linha['tipo']),
            (string) $linha['data_inicio'],
            (string) $linha['data_fim'],
            (string) $linha['observacao'],
            (string) $linha['funcionario_nome'],
            (bool) $linha['funcionario_desligado'],
            (int) $linha['funcionario_departamento_id'],
        );
    }
}
