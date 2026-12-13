<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\TipoAusencia;

/**
 * Critérios da listagem de ausências: funcionário, tipo, situação em relação
 * a hoje (agendada, em andamento, concluída) e página.
 */
final class FiltroAusencias
{
    public const POR_PAGINA_PADRAO = 20;
    public const POR_PAGINA_MAXIMO = 100;
    public const SITUACOES = ['agendada', 'em_andamento', 'concluida', 'atuais'];

    /**
     * @param string|null $situacao uma de SITUACOES; "atuais" = em andamento ou agendada
     */
    public function __construct(
        public readonly string $hoje,
        public readonly ?int $funcionarioId = null,
        public readonly ?TipoAusencia $tipo = null,
        public readonly ?string $situacao = null,
        public readonly int $pagina = 1,
        public readonly int $porPagina = self::POR_PAGINA_PADRAO,
        public readonly ?int $departamentoId = null,
    ) {
    }

    /** Restringe a um departamento (a equipe do gestor). */
    public function doDepartamento(int $departamentoId): self
    {
        return new self($this->hoje, $this->funcionarioId, $this->tipo, $this->situacao, $this->pagina, $this->porPagina, $departamentoId);
    }

    /** Restringe a um funcionário (o próprio, para o perfil funcionário). */
    public function doFuncionario(int $funcionarioId): self
    {
        return new self($this->hoje, $funcionarioId, $this->tipo, $this->situacao, $this->pagina, $this->porPagina, $this->departamentoId);
    }

    public function deslocamento(): int
    {
        return ($this->pagina - 1) * $this->porPagina;
    }
}
