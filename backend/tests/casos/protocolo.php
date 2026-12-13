<?php

declare(strict_types=1);

/**
 * Casos de protocolo: o que a API responde quando o pedido não é um CRUD
 * feliz — rota, verbo, corpo, CORS e cabeçalhos.
 */

function testeRotaInexistente(): int
{
    $resposta = api('GET', '/nao-existe');

    afirmarIgual(404, $resposta['status'], 'rota inexistente responde 404');
    afirmarIgual('route_not_found', corpo($resposta)['error']['code'] ?? '', 'com code route_not_found');

    return 2;
}

function testeMetodoNaoPermitido(): int
{
    $resposta = api('PUT', '/funcionarios', funcionario());

    afirmarIgual(405, $resposta['status'], 'verbo não suportado na rota responde 405');
    afirmarContem('GET', $resposta['cabecalhos']['allow'] ?? '', 'com os verbos aceitos no Allow');

    return 2;
}

function testeJsonInvalido(): int
{
    $resposta = requisitar(URL . '/funcionarios', 'POST', '{"nome":', [
        'Cookie' => 'sessao=' . sessaoDoRh(),
        'Content-Type' => 'application/json',
    ]);

    afirmarIgual(400, $resposta['status'], 'JSON quebrado responde 400');
    afirmarIgual('invalid_json', corpo($resposta)['error']['code'] ?? '', 'com code invalid_json');

    return 2;
}

function testeTipoDeConteudo(): int
{
    $resposta = requisitar(URL . '/funcionarios', 'POST', '{"nome":"x"}', [
        'Cookie' => 'sessao=' . sessaoDoRh(),
        'Content-Type' => 'text/plain',
    ]);

    afirmarIgual(415, $resposta['status'], 'corpo sem Content-Type JSON responde 415');
    afirmarIgual(
        'unsupported_media_type',
        corpo($resposta)['error']['code'] ?? '',
        'com code unsupported_media_type',
    );
    afirmarContem(
        'application/json',
        corpo($resposta)['error']['message'] ?? '',
        'e a mensagem ensina o cabeçalho certo',
    );

    $semCorpo = requisitar(URL . '/funcionarios', 'POST', null, ['Cookie' => 'sessao=' . sessaoDoRh()]);

    afirmarIgual(
        415,
        $semCorpo['status'],
        'POST sem corpo e sem Content-Type também é 415, não 422',
    );

    return 4;
}

function testeTipoDeConteudoSemCaixa(): int
{
    // O nome do tipo é case-insensitive (RFC 9110); "Application/JSON" vale.
    $resposta = requisitar(URL . '/funcionarios', 'POST', '{"nome":', [
        'Cookie' => 'sessao=' . sessaoDoRh(),
        'Content-Type' => 'Application/JSON; charset=UTF-8',
    ]);

    afirmarIgual(
        400,
        $resposta['status'],
        'Content-Type em outra caixa é aceito: o corpo quebrado é que responde 400',
    );
    afirmarIgual('invalid_json', corpo($resposta)['error']['code'] ?? '', 'com code invalid_json');
    afirmar(
        'em vez de 415',
        $resposta['status'] !== 415,
    );

    return 3;
}

function testeIdNaoNumerico(): int
{
    // A rota declara {id:int}: o valor não numérico nem chega ao controller.
    foreach (['/funcionarios/abc', '/funcionarios/1abc', '/funcionarios/12.5'] as $caminho) {
        $resposta = api('GET', $caminho);

        afirmarIgual(404, $resposta['status'], "$caminho responde 404");
        afirmarIgual(
            'route_not_found',
            corpo($resposta)['error']['code'] ?? '',
            "$caminho usa route_not_found, não not_found",
        );
    }

    $inexistente = api('GET', '/funcionarios/999999');

    afirmarIgual(404, $inexistente['status'], 'id numérico inexistente responde 404');
    afirmarIgual(
        'not_found',
        corpo($inexistente)['error']['code'] ?? '',
        'mas com not_found: a rota casou, o funcionário é que não existe',
    );

    return 7;
}

function testeCors(): int
{
    $preflight = requisitar(URL . '/funcionarios', 'OPTIONS', null, [
        'Origin' => ORIGEM,
        'Access-Control-Request-Method' => 'PUT',
    ]);
    $permitida = api('GET', '/funcionarios', null, ['Origin' => ORIGEM]);
    $estranha = api('GET', '/funcionarios', null, ['Origin' => 'http://invasor.example']);

    afirmarIgual(204, $preflight['status'], 'preflight responde 204');
    afirmarIgual(
        ORIGEM,
        $preflight['cabecalhos']['access-control-allow-origin'] ?? '',
        'autorizando a origem do frontend',
    );
    afirmarContem(
        'PUT',
        $preflight['cabecalhos']['access-control-allow-methods'] ?? '',
        'e os verbos que a API aceita',
    );
    afirmarIgual(
        ORIGEM,
        $permitida['cabecalhos']['access-control-allow-origin'] ?? '',
        'a resposta normal também traz o cabeçalho',
    );
    afirmar(
        'origem não autorizada não recebe o cabeçalho',
        !isset($estranha['cabecalhos']['access-control-allow-origin']),
    );

    return 5;
}

function testeConteudoJson(): int
{
    $resposta = api('GET', '/health');

    afirmarContem('application/json', $resposta['cabecalhos']['content-type'] ?? '', 'responde como JSON');
    afirmarIgual('nosniff', $resposta['cabecalhos']['x-content-type-options'] ?? '', 'e manda nosniff');

    return 2;
}

/** Defeito 11: OPTIONS só para caminhos que existem, com Allow. */
function testeOpcoes(): int
{
    $existente = requisitar(URL . '/funcionarios', 'OPTIONS', null);
    afirmarIgual(204, $existente['status'], 'OPTIONS em rota existente responde 204');
    afirmarIgual('GET, POST, HEAD, OPTIONS', $existente['cabecalhos']['allow'] ?? '', 'com os verbos no Allow');

    $inexistente = requisitar(URL . '/nao-existe', 'OPTIONS', null);
    afirmarIgual(404, $inexistente['status'], 'OPTIONS em rota inexistente responde 404');

    return 3;
}

/** Defeito 11: HEAD responde como GET, sem corpo. */
function testeHead(): int
{
    $resposta = requisitar(URL . '/health', 'HEAD', null);
    afirmarIgual(200, $resposta['status'], 'HEAD /health responde 200');
    afirmarIgual('', $resposta['corpo'], 'e não envia corpo');
    afirmarContem('application/json', $resposta['cabecalhos']['content-type'] ?? '', 'mas mantém o Content-Type do GET');

    return 3;
}

/** Defeito 5: corpo que é lista ou valor solto não passa por "objeto vazio". */
function testeCorpoNaoObjeto(): int
{
    $lista = requisitar(URL . '/funcionarios', 'POST', '[1,2]', ['Content-Type' => 'application/json', 'Cookie' => 'sessao=' . sessaoDoRh()]);
    afirmarIgual(400, $lista['status'], 'lista JSON no corpo responde 400');
    afirmarContem('objeto JSON', corpo($lista)['error']['message'] ?? '', 'explicando que o corpo deve ser objeto');

    $numero = requisitar(URL . '/funcionarios', 'POST', '42', ['Content-Type' => 'application/json', 'Cookie' => 'sessao=' . sessaoDoRh()]);
    afirmarIgual(400, $numero['status'], 'número solto no corpo responde 400');

    return 3;
}

/** Defeito 8: atrás do proxy, o Location leva o prefixo /api. */
function testeLocationComPrefixo(): int
{
    $resposta = api('POST', '/funcionarios', funcionario(), ['X-Forwarded-Prefix' => '/api']);
    $id = (int) (corpo($resposta)['data']['id'] ?? 0);

    try {
        afirmarIgual(201, $resposta['status'], 'cadastro atrás do proxy responde 201');
        afirmarIgual('/api/funcionarios/' . $id, $resposta['cabecalhos']['location'] ?? '', 'Location com o prefixo do proxy');

        $malicioso = api('POST', '/funcionarios', funcionario(), ['X-Forwarded-Prefix' => 'https://evil.example']);
        $outroId = (int) (corpo($malicioso)['data']['id'] ?? 0);
        apagar($outroId);
        afirmarIgual('/funcionarios/' . $outroId, $malicioso['cabecalhos']['location'] ?? '', 'prefixo que não é caminho é ignorado');
    } finally {
        apagar($id);
    }

    return 3;
}
