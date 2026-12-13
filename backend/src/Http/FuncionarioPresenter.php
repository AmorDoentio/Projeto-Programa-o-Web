<?php

declare(strict_types=1);

namespace App\Http;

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
     * @param array{departamentos: array<int, string>, cargos: array<int, string>} $rotulos
     * @return array<string, mixed>
     */
    public static function toArray(Funcionario $funcionario, array $rotulos): array
    {
        return [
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
        ];
    }

    /**
     * @param array{departamentos: array<int, string>, cargos: array<int, string>} $rotulos
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public static function pagina(Pagina $pagina, array $rotulos): array
    {
        return [
            'data' => array_map(static fn (Funcionario $f): array => self::toArray($f, $rotulos), $pagina->itens),
            'meta' => [
                'total' => $pagina->total,
                'pagina' => $pagina->pagina,
                'por_pagina' => $pagina->porPagina,
                'total_paginas' => $pagina->totalPaginas(),
            ],
        ];
    }
}
