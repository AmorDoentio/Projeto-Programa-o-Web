<?php

declare(strict_types=1);

/**
 * Casos de CRUD pela API: cada teste cria o próprio funcionário com CPF e
 * e-mail inéditos e apaga no fim, para que a ordem não importe e o banco
 * possa ter dados. O desligamento é a exceção: desligado é histórico e não
 * pode ser apagado, por isso a suíte HTTP roda num backend de teste à parte
 * (serviço backend-testes do docker-compose).
 */

function testeHealth(): int
{
    $resposta = api('GET', '/health');

    afirmarIgual(200, $resposta['status'], 'health responde 200');
    afirmarIgual(['status' => 'ok'], corpo($resposta), 'e informa que está de pé');

    return 2;
}

function testeLista(): int
{
    $resposta = api('GET', '/funcionarios');
    $dados = corpo($resposta);

    afirmarIgual(200, $resposta['status'], 'a lista responde 200');
    afirmar('data é uma lista', is_array($dados['data'] ?? null));
    afirmarIgual(
        ['total', 'pagina', 'por_pagina', 'total_paginas'],
        array_keys($dados['meta'] ?? []),
        'meta traz total e paginação',
    );
    afirmar('a página não passa do tamanho pedido', count($dados['data']) <= ($dados['meta']['por_pagina'] ?? 0));

    return 4;
}

function testeCriar(): int
{
    $dados = funcionario();
    $resposta = api('POST', '/funcionarios', $dados);
    $criado = corpo($resposta)['data'] ?? [];

    try {
        afirmarIgual(201, $resposta['status'], 'criar responde 201');
        afirmarIgual(
            '/funcionarios/' . ($criado['id'] ?? ''),
            $resposta['cabecalhos']['location'] ?? '',
            'com Location do recurso',
        );
        afirmar('devolve o id inteiro', is_int($criado['id'] ?? null));
        afirmarIgual(
            [preg_replace('/\D+/', '', (string) $dados['cpf']), '31987654321', 4500.5, 'ativo', null],
            [$criado['cpf'] ?? '', $criado['telefone'] ?? '', $criado['salario'] ?? 0, $criado['situacao'] ?? '', array_key_exists('data_desligamento', $criado) ? $criado['data_desligamento'] : 'x'],
            'CPF e telefone só com dígitos, salário em reais, situação ativa',
        );
        afirmarIgual(
            ['visao', 'id', 'nome', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'departamento', 'cargo', 'salario', 'data_admissao', 'situacao', 'data_desligamento', 'ausencia_atual'],
            array_keys($criado),
            'com todos os campos do contrato',
        );
        afirmarIgual(
            [vinculosDeTeste()['departamento'], vinculosDeTeste()['cargo'], true, true],
            [
                $criado['departamento']['id'] ?? 0,
                $criado['cargo']['id'] ?? 0,
                str_starts_with((string) ($criado['departamento']['nome'] ?? ''), 'Testes '),
                str_starts_with((string) ($criado['cargo']['nome'] ?? ''), 'Testador '),
            ],
            'com departamento e cargo como {id, nome}',
        );
    } finally {
        apagar((int) ($criado['id'] ?? 0));
    }

    return 6;
}

function testeCriarInvalido(): int
{
    $resposta = api('POST', '/funcionarios', ['nome' => '', 'cpf' => '123']);
    $erro = corpo($resposta)['error'] ?? [];

    afirmarIgual(422, $resposta['status'], 'dados inválidos respondem 422');
    afirmarIgual('validation_error', $erro['code'] ?? '', 'com code validation_error');
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'departamento_id', 'cargo_id', 'salario', 'data_admissao'],
        array_keys($erro['fields'] ?? []),
        'e um erro por campo',
    );

    return 3;
}

function testeDuplicados(): int
{
    $dados = funcionario();
    $id = cadastrar($dados);

    try {
        $repetido = api('POST', '/funcionarios', funcionario(['cpf' => $dados['cpf'], 'email' => strtoupper($dados['email'])]));
        $campos = corpo($repetido)['error']['fields'] ?? [];

        afirmarIgual(422, $repetido['status'], 'CPF e e-mail repetidos respondem 422');
        afirmarIgual(
            [
                'cpf' => 'Já existe um funcionário cadastrado com este CPF.',
                'email' => 'Já existe um funcionário cadastrado com este e-mail.',
            ],
            $campos,
            'com a mensagem em cada campo, mesmo com o e-mail em maiúsculas',
        );

        $cpf = preg_replace('/\D+/', '', (string) $dados['cpf']);
        $mesmoCpf = corpo(api('GET', '/funcionarios?busca=' . $cpf))['meta']['total'] ?? -1;
        afirmarIgual(1, $mesmoCpf, 'e só existe um funcionário com esse CPF');
    } finally {
        apagar($id);
    }

    return 3;
}

function testeBuscar(): int
{
    $dados = funcionario();
    $id = cadastrar($dados);

    try {
        $encontrado = api('GET', '/funcionarios/' . $id);
        $ausente = api('GET', '/funcionarios/999999');

        afirmarIgual(200, $encontrado['status'], 'buscar responde 200');
        afirmarIgual($dados['email'], corpo($encontrado)['data']['email'] ?? '', 'com o funcionário certo');
        afirmarIgual(404, $ausente['status'], 'id ausente responde 404');
        afirmarIgual(
            ['not_found', 'Funcionário não encontrado.'],
            [corpo($ausente)['error']['code'] ?? '', corpo($ausente)['error']['message'] ?? ''],
            'com code not_found',
        );
    } finally {
        apagar($id);
    }

    return 4;
}

function testeFiltros(): int
{
    $marca = 'Zuleica ' . ucfirst(strtr(bin2hex(random_bytes(4)), '0123456789', 'ghijklmnop'));
    $ativa = cadastrar(funcionario(['nome' => "$marca Árvore"]));
    $afastada = cadastrar(funcionario(['nome' => "$marca Bétula", 'situacao' => 'afastado']));

    try {
        $chave = strtolower(explode(' ', $marca)[1]);
        $todas = corpo(api('GET', '/funcionarios?busca=' . urlencode("zuleica $chave")));
        afirmarIgual(
            ["$marca Árvore", "$marca Bétula"],
            array_column($todas['data'] ?? [], 'nome'),
            'a busca por nome ignora maiúsculas e devolve em ordem alfabética',
        );

        $semAcento = corpo(api('GET', '/funcionarios?busca=' . urlencode("$chave betula")));
        afirmarIgual(["$marca Bétula"], array_column($semAcento['data'] ?? [], 'nome'), 'e ignora acentos');

        $soAfastadas = corpo(api('GET', '/funcionarios?situacao=afastado&busca=' . urlencode($chave)));
        afirmarIgual(["$marca Bétula"], array_column($soAfastadas['data'] ?? [], 'nome'), 'o filtro de situação combina com a busca');

        $pagina = corpo(api('GET', '/funcionarios?por_pagina=1&pagina=2&busca=' . urlencode($chave)));
        afirmarIgual(
            [["$marca Bétula"], 2, 2],
            [array_column($pagina['data'] ?? [], 'nome'), $pagina['meta']['total'] ?? 0, $pagina['meta']['total_paginas'] ?? 0],
            'a paginação devolve a segunda página e o total do filtro',
        );

        $ruim = api('GET', '/funcionarios?pagina=0&situacao=ferias');
        afirmarIgual(
            [422, ['situacao', 'pagina']],
            [$ruim['status'], array_keys(corpo($ruim)['error']['fields'] ?? [])],
            'parâmetros inválidos respondem 422 por parâmetro',
        );
    } finally {
        apagar($ativa);
        apagar($afastada);
    }

    return 5;
}

function testeAtualizar(): int
{
    $dados = funcionario();
    $id = cadastrar($dados);

    try {
        $alterado = api('PUT', '/funcionarios/' . $id, ['nome' => 'Maria Santos', 'situacao' => 'afastado'] + $dados);
        $ausente = api('PUT', '/funcionarios/999999', funcionario());

        afirmarIgual(200, $alterado['status'], 'atualizar responde 200');
        afirmarIgual(
            ['Maria Santos', 'afastado'],
            [corpo($alterado)['data']['nome'] ?? '', corpo($alterado)['data']['situacao'] ?? ''],
            'devolve o estado novo',
        );
        afirmarIgual(
            'Maria Santos',
            corpo(api('GET', '/funcionarios/' . $id))['data']['nome'] ?? '',
            'e a alteração fica gravada',
        );
        afirmarIgual(404, $ausente['status'], 'atualizar id ausente responde 404');

        $desligarPorPut = api('PUT', '/funcionarios/' . $id, ['situacao' => 'desligado'] + $dados);
        afirmarIgual(
            [422, ['situacao']],
            [$desligarPorPut['status'], array_keys(corpo($desligarPorPut)['error']['fields'] ?? [])],
            'o PUT não desliga: a situação "desligado" é recusada',
        );
    } finally {
        apagar($id);
    }

    return 5;
}

function testeDesligamento(): int
{
    $id = cadastrar(funcionario(['nome' => 'Teste Desligamento']));
    $caminho = '/funcionarios/' . $id . '/desligamento';

    $antesDaAdmissao = api('POST', $caminho, ['data_desligamento' => '2019-12-31']);
    afirmarIgual(
        [422, 'A data de desligamento não pode ser anterior à admissão (15/01/2020).'],
        [$antesDaAdmissao['status'], corpo($antesDaAdmissao)['error']['fields']['data_desligamento'] ?? ''],
        'desligamento antes da admissão responde 422',
    );

    $desligado = api('POST', $caminho, ['data_desligamento' => '2024-03-31']);
    afirmarIgual(
        [200, 'desligado', '2024-03-31'],
        [$desligado['status'], corpo($desligado)['data']['situacao'] ?? '', corpo($desligado)['data']['data_desligamento'] ?? ''],
        'desligar responde 200 com a situação e a data',
    );

    $deNovo = api('POST', $caminho, ['data_desligamento' => '2024-04-01']);
    $alterar = api('PUT', '/funcionarios/' . $id, funcionario());
    $excluir = api('DELETE', '/funcionarios/' . $id);
    afirmarIgual(
        [409, 409, 409],
        [$deNovo['status'], $alterar['status'], $excluir['status']],
        'desligar de novo, alterar ou excluir um desligado responde 409',
    );
    afirmarIgual('funcionario_desligado', corpo($excluir)['error']['code'] ?? '', 'com code funcionario_desligado');

    afirmarIgual(
        'desligado',
        corpo(api('GET', '/funcionarios/' . $id))['data']['situacao'] ?? '',
        'e o cadastro continua lá, como histórico',
    );

    $ausente = api('POST', '/funcionarios/999999/desligamento', ['data_desligamento' => '2024-01-01']);
    afirmarIgual(404, $ausente['status'], 'desligar id ausente responde 404');

    return 6;
}

function testeRemover(): int
{
    $id = cadastrar(funcionario());

    $removido = api('DELETE', '/funcionarios/' . $id);
    $depois = api('GET', '/funcionarios/' . $id);

    afirmarIgual(204, $removido['status'], 'remover responde 204');
    afirmarIgual('', $removido['corpo'], 'sem corpo');
    afirmarIgual(404, $depois['status'], 'e o funcionário some');

    return 3;
}
