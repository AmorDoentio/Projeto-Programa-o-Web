<?php

declare(strict_types=1);

/**
 * Departamentos e cargos vistos de fora: CRUD, nome único, faixa salarial e
 * exclusão bloqueada quando há funcionário vinculado.
 */
function testeDepartamentos(): int
{
    $nome = 'Depto ' . marcaNova();
    $criar = api('POST', '/departamentos', ['nome' => $nome, 'descricao' => 'Criado pela suíte HTTP']);
    $criado = corpo($criar)['data'] ?? [];
    $id = (int) ($criado['id'] ?? 0);
    $funcionario = 0;

    try {
        afirmarIgual(
            [201, '/departamentos/' . $id, ['id', 'nome', 'descricao', 'funcionarios_ativos'], 0],
            [$criar['status'], $criar['cabecalhos']['location'] ?? '', array_keys($criado), $criado['funcionarios_ativos'] ?? -1],
            'criar departamento responde 201 com Location e o contrato',
        );

        $repetido = api('POST', '/departamentos', ['nome' => strtoupper($nome)]);
        afirmarIgual(
            [422, ['nome' => 'Já existe um departamento com este nome.']],
            [$repetido['status'], corpo($repetido)['error']['fields'] ?? []],
            'nome repetido (outra caixa) responde 422',
        );

        $lista = corpo(api('GET', '/departamentos'))['data'] ?? [];
        afirmar('a lista traz o departamento novo', in_array($nome, array_column($lista, 'nome'), true));

        $funcionario = cadastrar(funcionario(['departamento_id' => $id]));
        afirmarIgual(
            1,
            corpo(api('GET', '/departamentos/' . $id))['data']['funcionarios_ativos'] ?? -1,
            'funcionarios_ativos conta quem está vinculado',
        );

        $emUso = api('DELETE', '/departamentos/' . $id);
        afirmarIgual(
            [409, 'departamento_em_uso'],
            [$emUso['status'], corpo($emUso)['error']['code'] ?? ''],
            'departamento com funcionário não é excluído (409)',
        );

        $novoNome = $nome . ' Renomeado';
        $atualizar = api('PUT', '/departamentos/' . $id, ['nome' => $novoNome]);
        afirmarIgual(
            [200, $novoNome, ''],
            [$atualizar['status'], corpo($atualizar)['data']['nome'] ?? '', corpo($atualizar)['data']['descricao'] ?? 'x'],
            'atualizar troca o nome (e a descrição omitida fica vazia)',
        );
        afirmarIgual(
            $novoNome,
            corpo(api('GET', '/funcionarios/' . $funcionario))['data']['departamento']['nome'] ?? '',
            'e o funcionário já mostra o nome novo',
        );

        afirmarIgual(
            [422, ['departamento_id' => 'O departamento selecionado não existe.']],
            (static function (): array {
                $r = api('POST', '/funcionarios', funcionario(['departamento_id' => 999999]));
                return [$r['status'], corpo($r)['error']['fields'] ?? []];
            })(),
            'funcionário com departamento inexistente responde 422',
        );

        apagar($funcionario);
        $funcionario = 0;
        afirmarIgual(204, api('DELETE', '/departamentos/' . $id)['status'], 'sem vínculos, o departamento é excluído (204)');
        afirmarIgual(404, api('GET', '/departamentos/' . $id)['status'], 'e some (404)');
        $id = 0;
    } finally {
        apagar($funcionario);
        if ($id > 0) {
            api('DELETE', '/departamentos/' . $id);
        }
    }

    return 10;
}

function testeCargos(): int
{
    $nome = 'Cargo ' . marcaNova();
    $criar = api('POST', '/cargos', ['nome' => $nome, 'salario_minimo' => '3000', 'salario_maximo' => '6000.00']);
    $criado = corpo($criar)['data'] ?? [];
    $id = (int) ($criado['id'] ?? 0);
    $funcionario = 0;

    try {
        afirmarIgual(
            [201, ['id', 'nome', 'salario_minimo', 'salario_maximo', 'funcionarios_ativos'], 3000, 6000],
            [$criar['status'], array_keys($criado), $criado['salario_minimo'] ?? 0, $criado['salario_maximo'] ?? 0],
            'criar cargo responde 201 com a faixa em reais',
        );

        $invertido = api('POST', '/cargos', ['nome' => $nome . ' B', 'salario_minimo' => 5000, 'salario_maximo' => 4000]);
        afirmarIgual(
            [422, ['salario_maximo' => 'O salário máximo não pode ser menor que o mínimo.']],
            [$invertido['status'], corpo($invertido)['error']['fields'] ?? []],
            'faixa invertida responde 422',
        );

        $fora = api('POST', '/funcionarios', funcionario(['cargo_id' => $id, 'salario' => '7000']));
        afirmarIgual(
            [422, ['salario' => "Para o cargo $nome, o salário deve estar entre R$ 3.000,00 e R$ 6.000,00."]],
            [$fora['status'], corpo($fora)['error']['fields'] ?? []],
            'salário fora da faixa do cargo responde 422 com a faixa na mensagem',
        );

        $funcionario = cadastrar(funcionario(['cargo_id' => $id, 'salario' => '5500']));
        afirmar('salário dentro da faixa é aceito', $funcionario > 0);

        $estreitar = api('PUT', '/cargos/' . $id, ['nome' => $nome, 'salario_minimo' => 3000, 'salario_maximo' => 5000]);
        afirmarIgual(
            [409, 'faixa_salarial_em_uso'],
            [$estreitar['status'], corpo($estreitar)['error']['code'] ?? ''],
            'faixa nova que deixa funcionário de fora responde 409',
        );

        $ampliar = api('PUT', '/cargos/' . $id, ['nome' => $nome, 'salario_minimo' => 2500, 'salario_maximo' => 5500]);
        afirmarIgual(
            [200, 2500, 5500, 1],
            [
                $ampliar['status'],
                corpo($ampliar)['data']['salario_minimo'] ?? 0,
                corpo($ampliar)['data']['salario_maximo'] ?? 0,
                corpo(api('GET', '/cargos/' . $id))['data']['funcionarios_ativos'] ?? 0,
            ],
            'faixa que ainda cobre todos é aceita',
        );

        $emUso = api('DELETE', '/cargos/' . $id);
        afirmarIgual([409, 'cargo_em_uso'], [$emUso['status'], corpo($emUso)['error']['code'] ?? ''], 'cargo com funcionário não é excluído');

        $filtrado = corpo(api('GET', '/funcionarios?cargo_id=' . $id))['data'] ?? [];
        afirmarIgual([$funcionario], array_column($filtrado, 'id'), 'o filtro cargo_id traz só quem tem o cargo');

        $filtroRuim = api('GET', '/funcionarios?departamento_id=abc');
        afirmarIgual(
            [422, ['departamento_id' => 'O departamento do filtro é inválido.']],
            [$filtroRuim['status'], corpo($filtroRuim)['error']['fields'] ?? []],
            'filtro de departamento inválido responde 422',
        );

        apagar($funcionario);
        $funcionario = 0;
        afirmarIgual(204, api('DELETE', '/cargos/' . $id)['status'], 'sem vínculos, o cargo é excluído');
        $id = 0;
    } finally {
        apagar($funcionario);
        if ($id > 0) {
            api('DELETE', '/cargos/' . $id);
        }
    }

    return 10;
}
