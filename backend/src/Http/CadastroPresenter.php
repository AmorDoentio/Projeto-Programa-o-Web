<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Cargo;
use App\Domain\Departamento;

/**
 * Formato JSON de departamentos e cargos. `funcionarios_ativos` conta quem
 * está ativo ou afastado; desligados ficam de fora.
 */
final class CadastroPresenter
{
    /**
     * @return array<string, int|string|null>
     */
    public static function departamento(Departamento $departamento, int $ativos = 0): array
    {
        return [
            'id' => $departamento->id,
            'nome' => $departamento->nome,
            'descricao' => $departamento->descricao,
            'funcionarios_ativos' => $ativos,
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    public static function cargo(Cargo $cargo, int $ativos = 0, bool $comFaixa = true): array
    {
        $dados = [
            'id' => $cargo->id,
            'nome' => $cargo->nome,
            'salario_minimo' => $cargo->salarioMinimoCentavos / 100,
            'salario_maximo' => $cargo->salarioMaximoCentavos / 100,
            'funcionarios_ativos' => $ativos,
        ];

        // A faixa diz quase quanto cada um ganha: fora do RH ela não sai.
        if (!$comFaixa) {
            unset($dados['salario_minimo'], $dados['salario_maximo']);
        }

        return $dados;
    }
}
