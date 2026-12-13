<?php

declare(strict_types=1);

/**
 * Férias e afastamentos vistos de fora. As datas são relativas a hoje,
 * porque a API usa o relógio do servidor.
 */
function dataDaqui(int $dias): string
{
    return (new DateTimeImmutable('today'))->modify(sprintf('%+d days', $dias))->format('Y-m-d');
}

function testeAusencias(): int
{
    $id = cadastrar(funcionario(['data_admissao' => dataDaqui(-400)]));
    $base = '/funcionarios/' . $id . '/ausencias';

    try {
        $criar = api('POST', $base, ['tipo' => 'ferias', 'data_inicio' => dataDaqui(-2), 'data_fim' => dataDaqui(7), 'observacao' => 'Verão']);
        $ferias = corpo($criar)['data'] ?? [];
        afirmarIgual(
            [201, '/ausencias/' . ($ferias['id'] ?? ''), 10, 'em_andamento', 'Férias', ['id' => $id, 'nome' => 'Maria da Silva', 'desligado' => false]],
            [$criar['status'], $criar['cabecalhos']['location'] ?? '', $ferias['dias'] ?? 0, $ferias['situacao'] ?? '', $ferias['tipo_rotulo'] ?? '', $ferias['funcionario'] ?? []],
            'criar férias responde 201, com dias, situação e funcionário',
        );

        $longa = api('POST', $base, ['tipo' => 'ferias', 'data_inicio' => dataDaqui(20), 'data_fim' => dataDaqui(50)]);
        afirmarIgual(
            [422, ['data_fim' => 'As férias podem ter no máximo 30 dias por período (este tem 31).']],
            [$longa['status'], corpo($longa)['error']['fields'] ?? []],
            'férias de 31 dias respondem 422',
        );

        $sobreposta = api('POST', $base, ['tipo' => 'licenca_medica', 'data_inicio' => dataDaqui(7), 'data_fim' => dataDaqui(9)]);
        afirmarIgual(
            [422, 'data_inicio'],
            [$sobreposta['status'], array_key_first(corpo($sobreposta)['error']['fields'] ?? [])],
            'período sobreposto responde 422 em data_inicio',
        );

        $antes = api('POST', $base, ['tipo' => 'outro', 'data_inicio' => dataDaqui(-401), 'data_fim' => dataDaqui(-401)]);
        afirmarIgual(422, $antes['status'], 'antes da admissão responde 422');

        $lista = corpo(api('GET', $base . '?situacao=atuais'));
        afirmarIgual([1, $ferias['id'] ?? 0], [$lista['meta']['total'] ?? 0, $lista['data'][0]['id'] ?? 0], 'a lista do funcionário traz as férias');

        $geral = corpo(api('GET', '/ausencias?situacao=em_andamento&tipo=ferias&funcionario_id=' . $id));
        afirmarIgual(1, $geral['meta']['total'] ?? 0, 'e a lista geral filtra por situação, tipo e funcionário');

        $doFuncionario = corpo(api('GET', '/funcionarios/' . $id))['data']['ausencia_atual'] ?? null;
        afirmarIgual(
            ['ferias', dataDaqui(7)],
            [$doFuncionario['tipo'] ?? '', $doFuncionario['data_fim'] ?? ''],
            'o funcionário mostra a ausência em andamento',
        );

        $desligarAntes = api('POST', '/funcionarios/' . $id . '/desligamento', ['data_desligamento' => dataDaqui(0)]);
        afirmarIgual(
            [422, 'data_desligamento'],
            [$desligarAntes['status'], array_key_first(corpo($desligarAntes)['error']['fields'] ?? [])],
            'não desliga antes do fim das férias',
        );

        $encurtar = api('PUT', '/ausencias/' . ($ferias['id'] ?? 0), ['tipo' => 'ferias', 'data_inicio' => dataDaqui(-2), 'data_fim' => dataDaqui(-1)]);
        afirmarIgual(
            [200, 'concluida', ''],
            [$encurtar['status'], corpo($encurtar)['data']['situacao'] ?? '', corpo($encurtar)['data']['observacao'] ?? 'x'],
            'atualizar encurta as férias (observação omitida fica vazia)',
        );

        $semTipo = api('GET', '/ausencias?tipo=folga');
        afirmarIgual([422, ['tipo']], [$semTipo['status'], array_keys(corpo($semTipo)['error']['fields'] ?? [])], 'filtro de tipo inválido');

        afirmarIgual(404, api('GET', '/funcionarios/999999/ausencias')['status'], 'funcionário inexistente responde 404');
        afirmarIgual(404, api('PUT', '/ausencias/999999', ['tipo' => 'outro'])['status'], 'ausência inexistente responde 404');

        $desligar = api('POST', '/funcionarios/' . $id . '/desligamento', ['data_desligamento' => dataDaqui(0)]);
        afirmarIgual(200, $desligar['status'], 'depois de encurtar, o desligamento passa');

        $nova = api('POST', $base, ['tipo' => 'ferias', 'data_inicio' => dataDaqui(5), 'data_fim' => dataDaqui(6)]);
        $apagar = api('DELETE', '/ausencias/' . ($ferias['id'] ?? 0));
        afirmarIgual(
            [409, 'funcionario_desligado', 409],
            [$nova['status'], corpo($nova)['error']['code'] ?? '', $apagar['status']],
            'desligado não recebe nem perde ausências (409)',
        );
    } finally {
        apagar($id);
    }

    return 14;
}

function testeAusenciaExcluida(): int
{
    $id = cadastrar(funcionario(['data_admissao' => dataDaqui(-100)]));

    try {
        $criada = corpo(api('POST', '/funcionarios/' . $id . '/ausencias', [
            'tipo' => 'licenca_paternidade', 'data_inicio' => dataDaqui(10), 'data_fim' => dataDaqui(29),
        ]))['data'] ?? [];
        afirmarIgual(['agendada', 20], [$criada['situacao'] ?? '', $criada['dias'] ?? 0], 'licença futura fica agendada');
        afirmarIgual(204, api('DELETE', '/ausencias/' . ($criada['id'] ?? 0))['status'], 'excluir ausência responde 204');
        afirmarIgual(404, api('GET', '/ausencias/' . ($criada['id'] ?? 0))['status'], 'e ela some');
    } finally {
        apagar($id);
    }

    return 3;
}
