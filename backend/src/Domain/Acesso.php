<?php

declare(strict_types=1);

namespace App\Domain;

use App\Exception\HttpException;

/**
 * Quem pode ver e fazer o quê. Uma regra por método, aplicada pelos
 * controllers antes de chamar o serviço e ao montar a resposta.
 *
 *   RH          → tudo.
 *   Gestor      → a equipe (funcionários do mesmo departamento) com os dados
 *                 profissionais, sem salário nem documentos; registra e
 *                 altera férias e afastamentos da equipe, menos os próprios.
 *   Funcionário → o próprio cadastro completo; dos colegas, o diretório.
 *
 * O próprio cadastro é sempre completo, inclusive o salário.
 */
final class Acesso
{
    public const COMPLETA = 'completa';
    public const PROFISSIONAL = 'profissional';
    public const DIRETORIO = 'diretorio';

    public function __construct(public readonly Usuario $usuario)
    {
    }

    public function rh(): bool
    {
        return $this->usuario->rh();
    }

    public function exigirRh(): void
    {
        if (!$this->rh()) {
            throw self::negado();
        }
    }

    /** "completa", "profissional" ou "diretorio". */
    public function visaoDoFuncionario(int $funcionarioId, int $departamentoId): string
    {
        if ($this->rh() || $funcionarioId === $this->usuario->funcionarioId) {
            return self::COMPLETA;
        }

        return $this->daEquipe($departamentoId) ? self::PROFISSIONAL : self::DIRETORIO;
    }

    /** Férias e afastamentos: RH, o próprio funcionário e o gestor da equipe. */
    public function podeVerAusenciasDe(int $funcionarioId, int $departamentoId): bool
    {
        return $this->rh() || $funcionarioId === $this->usuario->funcionarioId || $this->daEquipe($departamentoId);
    }

    /** Registrar, alterar ou excluir: RH, ou o gestor para a equipe (não para si). */
    public function podeGerenciarAusenciasDe(int $funcionarioId, int $departamentoId): bool
    {
        return $this->rh() || ($this->daEquipe($departamentoId) && $funcionarioId !== $this->usuario->funcionarioId);
    }

    /** Faixas salariais dos cargos são do RH, como os salários. */
    public function podeVerFaixasSalariais(): bool
    {
        return $this->rh();
    }

    private function daEquipe(int $departamentoId): bool
    {
        return $this->usuario->perfil === Perfil::Gestor && $this->usuario->departamentoId === $departamentoId;
    }

    public static function negado(): HttpException
    {
        return new HttpException(403, 'acesso_negado', 'Seu perfil não tem permissão para esta ação.');
    }

    public static function naoAutenticado(): HttpException
    {
        return new HttpException(401, 'nao_autenticado', 'Sua sessão expirou ou você não entrou. Faça login para continuar.');
    }
}
