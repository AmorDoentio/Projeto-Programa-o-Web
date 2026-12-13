<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Acesso;
use App\Domain\Ausencia;
use App\Domain\Funcionario;
use App\Repository\Pagina;

/**
 * Converte a entidade no contrato JSON da API.
 * Fica na camada HTTP para que o domínio não conheça o formato de resposta.
 *
 * O salário sai em reais (número com até duas casas), embora seja guardado
 * em centavos.
 */
final class FuncionarioPresenter
{
    /**
     * Campos de cada visão (null = todos). Profissional: o que o gestor vê da
     * equipe, sem salário, CPF, RG e nascimento. Diretório: o que qualquer
     * colega vê.
     */
    private const CAMPOS_POR_VISAO = [
        Acesso::COMPLETA => null,
        Acesso::PROFISSIONAL => [
            'id', 'nome', 'email', 'telefone', 'departamento', 'cargo',
            'data_admissao', 'situacao', 'data_desligamento', 'ausencia_atual',
        ],
        Acesso::DIRETORIO => ['id', 'nome', 'email', 'telefone', 'departamento', 'cargo'],
    ];

    /**
     * @param array{departamentos: array<int, string>, cargos: array<int, string>} $rotulos
     * @return array<string, mixed>
     */
    public static function toArray(
        Funcionario $funcionario,
        array $rotulos,
        ?Ausencia $ausenciaAtual = null,
        string $visao = Acesso::COMPLETA,
    ): array {
        $completo = [
            'id' => $funcionario->id(),
            'nome' => $funcionario->nome(),
            'cpf' => $funcionario->cpf()->digitos(),
            'rg' => $funcionario->rg(),
            'data_nascimento' => $funcionario->dataNascimento(),
            'email' => $funcionario->email(),
            'telefone' => $funcionario->telefone(),
            'departamento' => [
                'id' => $funcionario->departamentoId(),
                'nome' => $rotulos['departamentos'][$funcionario->departamentoId()] ?? '',
            ],
            'cargo' => [
                'id' => $funcionario->cargoId(),
                'nome' => $rotulos['cargos'][$funcionario->cargoId()] ?? '',
            ],
            'salario' => $funcionario->salarioCentavos() / 100,
            'data_admissao' => $funcionario->dataAdmissao(),
            'situacao' => $funcionario->situacao()->value,
            'data_desligamento' => $funcionario->dataDesligamento(),
            'ausencia_atual' => $ausenciaAtual === null ? null : [
                'id' => $ausenciaAtual->id,
                'tipo' => $ausenciaAtual->tipo->value,
                'tipo_rotulo' => $ausenciaAtual->tipo->rotulo(),
                'data_inicio' => $ausenciaAtual->dataInicio,
                'data_fim' => $ausenciaAtual->dataFim,
            ],
        ];

        // As visões reduzidas não mandam o campo, em vez de mandá-lo vazio:
        // o que não pode ser visto nem chega ao navegador.
        // array_key_exists e não ??: a visão completa vale null (todos os campos).
        $campos = array_key_exists($visao, self::CAMPOS_POR_VISAO)
            ? self::CAMPOS_POR_VISAO[$visao]
            : self::CAMPOS_POR_VISAO[Acesso::DIRETORIO];

        return ['visao' => $visao] + ($campos === null ? $completo : array_intersect_key($completo, array_flip($campos)));
    }

    /**
     * @param array{departamentos: array<int, string>, cargos: array<int, string>} $rotulos
     * @param array<int, Ausencia> $ausencias em andamento, por id de funcionário
     * @param (callable(Funcionario): string)|null $visao visão de cada item (padrão: completa)
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public static function pagina(Pagina $pagina, array $rotulos, array $ausencias = [], ?callable $visao = null): array
    {
        return [
            'data' => array_map(
                static fn (Funcionario $f): array => self::toArray(
                    $f,
                    $rotulos,
                    $ausencias[$f->id()] ?? null,
                    $visao === null ? Acesso::COMPLETA : $visao($f),
                ),
                $pagina->itens,
            ),
            'meta' => [
                'total' => $pagina->total,
                'pagina' => $pagina->pagina,
                'por_pagina' => $pagina->porPagina,
                'total_paginas' => $pagina->totalPaginas(),
            ],
        ];
    }
}
