<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Ausencia;
use App\Domain\Departamento;
use App\Domain\Perfil;
use App\Domain\Usuario;

/**
 * Números e listas do painel (a tela inicial). Cada perfil vê o seu recorte,
 * com as mesmas fronteiras das outras rotas:
 *
 * - RH: a empresa inteira, com os desligados e a divisão por departamento;
 * - gestor: o departamento dele (a equipe);
 * - funcionário: só as próprias férias e afastamentos.
 *
 * Usa os serviços que já existem (nada de SQL próprio), então as regras de
 * situação e de "em andamento" são as mesmas da listagem.
 */
final class PainelService
{
    /** Quantos itens vão nas listas "ausentes hoje" e "próximas". */
    public const LIMITE_DAS_LISTAS = 5;

    public function __construct(
        private readonly FuncionarioService $funcionarios,
        private readonly AusenciaService $ausencias,
        private readonly DepartamentoService $departamentos,
    ) {
    }

    /**
     * @return array{
     *   escopo: string,
     *   departamento: ?Departamento,
     *   contagens: array<string, int>,
     *   por_departamento: array<int, array{departamento: Departamento, ativos: int}>,
     *   ausentes_hoje: Ausencia[],
     *   proximas_ausencias: Ausencia[],
     * }
     */
    public function resumo(Usuario $usuario): array
    {
        return match ($usuario->perfil) {
            Perfil::Rh => $this->daEmpresa(),
            Perfil::Gestor => $this->daEquipe((int) $usuario->departamentoId),
            Perfil::Funcionario => $this->pessoal((int) $usuario->funcionarioId),
        };
    }

    public function hoje(): string
    {
        return $this->ausencias->hoje();
    }

    private function daEmpresa(): array
    {
        [$departamentos, $ativosPorId] = $this->departamentos->listar();
        [$ausentes, $totalAusentes] = $this->ausencias('em_andamento');
        [$proximas, $totalAgendadas] = $this->ausencias('agendada');

        return [
            'escopo' => 'empresa',
            'departamento' => null,
            'contagens' => [
                'ativos' => $this->contar('ativo'),
                'afastados' => $this->contar('afastado'),
                'desligados' => $this->contar('desligado'),
                'ausentes_hoje' => $totalAusentes,
                'ausencias_agendadas' => $totalAgendadas,
            ],
            'por_departamento' => array_map(
                static fn (Departamento $d): array => ['departamento' => $d, 'ativos' => $ativosPorId[$d->id] ?? 0],
                $departamentos,
            ),
            'ausentes_hoje' => $ausentes,
            'proximas_ausencias' => $proximas,
        ];
    }

    private function daEquipe(int $departamentoId): array
    {
        [$ausentes, $totalAusentes] = $this->ausencias('em_andamento', $departamentoId);
        [$proximas, $totalAgendadas] = $this->ausencias('agendada', $departamentoId);

        return [
            'escopo' => 'equipe',
            'departamento' => $this->departamentos->buscar($departamentoId),
            'contagens' => [
                'ativos' => $this->contar('ativo', $departamentoId),
                'afastados' => $this->contar('afastado', $departamentoId),
                'ausentes_hoje' => $totalAusentes,
                'ausencias_agendadas' => $totalAgendadas,
            ],
            'por_departamento' => [],
            'ausentes_hoje' => $ausentes,
            'proximas_ausencias' => $proximas,
        ];
    }

    private function pessoal(int $funcionarioId): array
    {
        [$atual] = $this->ausencias('em_andamento', null, $funcionarioId);
        [$proximas, $totalAgendadas] = $this->ausencias('agendada', null, $funcionarioId);

        return [
            'escopo' => 'pessoal',
            'departamento' => null,
            'contagens' => ['ausencias_agendadas' => $totalAgendadas],
            'por_departamento' => [],
            'ausentes_hoje' => $atual,
            'proximas_ausencias' => $proximas,
        ];
    }

    private function contar(string $situacao, ?int $departamentoId = null): int
    {
        $parametros = ['situacao' => $situacao, 'por_pagina' => '1'];

        if ($departamentoId !== null) {
            $parametros['departamento_id'] = (string) $departamentoId;
        }

        return $this->funcionarios->listar($parametros)->total;
    }

    /**
     * @return array{0: Ausencia[], 1: int} as primeiras (por data de início) e o total
     */
    private function ausencias(string $situacao, ?int $departamentoId = null, ?int $funcionarioId = null): array
    {
        $pagina = $this->ausencias->listar(
            ['situacao' => $situacao, 'por_pagina' => (string) self::LIMITE_DAS_LISTAS],
            $departamentoId,
            $funcionarioId,
        );

        return [$pagina->itens, $pagina->total];
    }
}
