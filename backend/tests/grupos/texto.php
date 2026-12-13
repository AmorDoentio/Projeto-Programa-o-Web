<?php

declare(strict_types=1);

use App\Domain\Data;
use App\Domain\Texto;
use App\Repository\FiltroFuncionarios;

/**
 * Normalização de texto, leitura de datas e interpretação da busca.
 */
function testeTexto(): int
{
    $casos = 0;

    $chaves = [
        'José da Silva' => 'jose da silva',
        "Jose\u{0301}" => 'jose',
        'ÁLVARO  CONCEIÇÃO' => 'alvaro conceicao',
        "D'Ávila" => "d'avila",
    ];
    foreach ($chaves as $nome => $chave) {
        afirmarIgual($chave, Texto::chaveDeBusca($nome), "chave de busca de \"$nome\"");
        $casos++;
    }

    afirmarIgual(4, Texto::tamanho("Jose\u{0301}"), 'acento combinante não conta no tamanho');
    $casos++;

    afirmar('lê data ISO válida', Data::ler('2024-02-29') !== null);
    $casos++;
    foreach (['2023-02-29', '2024-2-3', '29/02/2024', '2024-02-29T10:00', ''] as $invalida) {
        afirmarIgual(null, Data::ler($invalida), "recusa a data \"$invalida\"");
        $casos++;
    }
    afirmarIgual(
        [13, 14],
        [
            Data::anosEntre(new DateTimeImmutable('2006-01-16'), new DateTimeImmutable('2020-01-15')),
            Data::anosEntre(new DateTimeImmutable('2006-01-15'), new DateTimeImmutable('2020-01-15')),
        ],
        'anos completos: o aniversário conta no próprio dia',
    );
    $casos++;

    $porNome = new FiltroFuncionarios('  José ');
    afirmarIgual(['jose', ''], [$porNome->buscaPorNome(), $porNome->buscaPorCpf()], 'busca com letras procura no nome');
    $casos++;
    $porCpf = new FiltroFuncionarios('529.982-');
    afirmarIgual(['', '529982'], [$porCpf->buscaPorNome(), $porCpf->buscaPorCpf()], 'busca só com números procura no CPF');
    $casos++;
    afirmarIgual(20, (new FiltroFuncionarios('', null, 3, 10))->deslocamento(), 'a página 3 de 10 começa no 21º');
    $casos++;

    return $casos;
}
