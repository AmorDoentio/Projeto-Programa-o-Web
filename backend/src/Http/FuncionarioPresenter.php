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
     * @return array<string, int|float|string|null>
     */
    public static function toArray(Funcionario $funcionario): array
    {
        return [
            'id' => $funcionario->id(),
            'nome' => $funcionario->nome(),
            'cpf' => $funcionario->cpf()->digitos(),
            'rg' => $funcionario->rg(),
            'data_nascimento' => $funcionario->dataNascimento(),
            'email' => $funcionario->email(),
            'telefone' => $funcionario->telefone(),
            'salario' => $funcionario->salarioCentavos() / 100,
            'data_admissao' => $funcionario->dataAdmissao(),
            'situacao' => $funcionario->situacao()->value,
            'data_desligamento' => $funcionario->dataDesligamento(),
        ];
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public static function pagina(Pagina $pagina): array
    {
        return [
            'data' => array_map([self::class, 'toArray'], $pagina->itens),
            'meta' => [
                'total' => $pagina->total,
                'pagina' => $pagina->pagina,
                'por_pagina' => $pagina->porPagina,
                'total_paginas' => $pagina->totalPaginas(),
            ],
        ];
    }
}
