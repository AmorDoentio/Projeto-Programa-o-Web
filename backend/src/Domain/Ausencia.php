<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Férias ou afastamento de um funcionário: período fechado, com as duas
 * datas incluídas (de 01/07 a 10/07 são 10 dias).
 *
 * $funcionarioNome, $funcionarioDesligado e $funcionarioDepartamentoId vêm do
 * cadastro do funcionário: o repositório os preenche ao ler, para a listagem
 * não precisar de uma consulta por linha e as permissões saberem a equipe.
 */
final class Ausencia
{
    public function __construct(
        public readonly ?int $id,
        public readonly int $funcionarioId,
        public readonly TipoAusencia $tipo,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly string $observacao = '',
        public readonly string $funcionarioNome = '',
        public readonly bool $funcionarioDesligado = false,
        public readonly ?int $funcionarioDepartamentoId = null,
    ) {
    }

    public function comId(int $id): self
    {
        return new self(
            $id,
            $this->funcionarioId,
            $this->tipo,
            $this->dataInicio,
            $this->dataFim,
            $this->observacao,
            $this->funcionarioNome,
            $this->funcionarioDesligado,
            $this->funcionarioDepartamentoId,
        );
    }

    public static function diasEntre(string $inicio, string $fim): int
    {
        $de = Data::ler($inicio);
        $ate = Data::ler($fim);

        return $de === null || $ate === null ? 0 : (int) $de->diff($ate)->format('%r%a') + 1;
    }

    public function dias(): int
    {
        return self::diasEntre($this->dataInicio, $this->dataFim);
    }

    /** "agendada", "em_andamento" ou "concluida", em relação a $hoje (AAAA-MM-DD). */
    public function situacaoEm(string $hoje): string
    {
        if ($hoje < $this->dataInicio) {
            return 'agendada';
        }

        return $hoje > $this->dataFim ? 'concluida' : 'em_andamento';
    }

    /** "Férias de 01/07/2025 a 10/07/2025", para mensagens de conflito. */
    public function descricao(): string
    {
        return sprintf('%s de %s a %s', $this->tipo->rotulo(), self::formatar($this->dataInicio), self::formatar($this->dataFim));
    }

    public static function formatar(string $iso): string
    {
        $partes = explode('-', $iso);

        return count($partes) === 3 ? "$partes[2]/$partes[1]/$partes[0]" : $iso;
    }
}
