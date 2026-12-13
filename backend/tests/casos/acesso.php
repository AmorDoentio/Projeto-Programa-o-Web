<?php

declare(strict_types=1);

/**
 * Login e perfis vistos de fora: cookie, 401 sem sessão, 403 por perfil e
 * os campos que cada perfil recebe.
 */
function testeLogin(): int
{
    $semSessao = api('GET', '/funcionarios', null, ['Cookie' => '']);
    afirmarIgual([401, 'nao_autenticado'], [$semSessao['status'], corpo($semSessao)['error']['code'] ?? ''], 'sem sessão, 401');

    $inventada = api('GET', '/funcionarios', null, como(str_repeat('a', 64)));
    afirmarIgual(401, $inventada['status'], 'token inventado, 401');

    afirmarIgual(404, api('GET', '/nao-existe', null, ['Cookie' => ''])['status'], 'rota inexistente continua 404, sem pedir login');
    afirmarIgual(200, api('GET', '/health', null, ['Cookie' => ''])['status'], '/health não pede login');

    $errada = api('POST', '/auth/login', ['email' => 'admin@empresa.com.br', 'senha' => 'Errada123'], ['Cookie' => '']);
    afirmarIgual([401, 'E-mail ou senha incorretos.'], [$errada['status'], corpo($errada)['error']['message'] ?? ''], 'senha errada, 401');

    $login = api('POST', '/auth/login', [
        'email' => getenv('ADMIN_EMAIL') ?: 'admin@empresa.com.br',
        'senha' => getenv('ADMIN_SENHA') ?: 'Admin1234',
    ], ['Cookie' => '']);
    $cookie = $login['cabecalhos']['set-cookie'] ?? '';
    afirmar('o cookie é HttpOnly, SameSite=Strict e vale para todo o site', str_contains($cookie, 'HttpOnly')
        && str_contains($cookie, 'SameSite=Strict') && str_contains($cookie, 'Path=/'), $cookie);
    afirmar('e a resposta não traz o hash da senha', !str_contains($login['corpo'], 'senha'), $login['corpo']);

    $token = tokenDoLogin($login);
    afirmarIgual('rh', corpo(api('GET', '/auth/me', null, como($token)))['data']['perfil'] ?? '', '/auth/me devolve o usuário da sessão');

    $sair = api('POST', '/auth/logout', null, como($token));
    afirmar('sair responde 204 e apaga o cookie', $sair['status'] === 204 && str_contains($sair['cabecalhos']['set-cookie'] ?? '', 'Max-Age=0'));
    afirmarIgual(401, api('GET', '/auth/me', null, como($token))['status'], 'e a sessão deixa de valer');

    return 10;
}

function testePerfis(): int
{
    $marca = marcaNova();
    $outroDepartamento = (int) (corpo(api('POST', '/departamentos', ['nome' => "Outro $marca"]))['data']['id'] ?? 0);
    $gestorId = cadastrar(funcionario(['nome' => 'Gil Gestor']));
    $colegaId = cadastrar(funcionario(['nome' => 'Fabi Colega']));
    $foraId = cadastrar(funcionario(['nome' => 'Rui De Fora', 'departamento_id' => $outroDepartamento]));
    $criados = [];

    try {
        $senha = 'Teste1234';
        $novoUsuario = static function (string $perfil, int $funcionarioId) use ($senha, &$criados): string {
            $email = $perfil . '.' . bin2hex(random_bytes(4)) . '@empresa.com.br';
            $resposta = api('POST', '/usuarios', ['email' => $email, 'senha' => $senha, 'perfil' => $perfil, 'funcionario_id' => $funcionarioId]);
            $criados[] = (int) (corpo($resposta)['data']['id'] ?? 0);

            return entrar($email, $senha);
        };
        $gestor = $novoUsuario('gestor', $gestorId);
        $colega = $novoUsuario('funcionario', $colegaId);

        $visoes = static function (string $token): array {
            $itens = corpo(api('GET', '/funcionarios?por_pagina=100', null, como($token)))['data'] ?? [];

            return array_column($itens, 'visao', 'id');
        };
        $doGestor = $visoes($gestor);
        afirmarIgual(
            ['completa', 'profissional', 'diretorio'],
            [$doGestor[$gestorId] ?? '', $doGestor[$colegaId] ?? '', $doGestor[$foraId] ?? ''],
            'gestor: o próprio completo, a equipe profissional, os outros no diretório',
        );
        $doColega = $visoes($colega);
        afirmarIgual(
            ['completa', 'diretorio'],
            [$doColega[$colegaId] ?? '', $doColega[$gestorId] ?? ''],
            'funcionário: o próprio completo, os colegas no diretório',
        );

        $daEquipe = corpo(api('GET', '/funcionarios/' . $colegaId, null, como($gestor)))['data'] ?? [];
        afirmar(
            'o gestor não recebe salário nem documentos da equipe',
            !array_key_exists('salario', $daEquipe) && !array_key_exists('cpf', $daEquipe) && isset($daEquipe['data_admissao']),
            json_encode($daEquipe),
        );
        $proprio = corpo(api('GET', '/funcionarios/' . $colegaId, null, como($colega)))['data'] ?? [];
        afirmar('o funcionário vê o próprio salário', array_key_exists('salario', $proprio));
        afirmar(
            'cargos sem faixa salarial fora do RH',
            !array_key_exists('salario_minimo', corpo(api('GET', '/cargos', null, como($colega)))['data'][0] ?? ['salario_minimo' => 1]),
        );

        $proibidos = [
            ['POST', '/funcionarios', funcionario()],
            ['PUT', '/funcionarios/' . $colegaId, funcionario()],
            ['POST', '/departamentos', ['nome' => 'X ' . $marca]],
            ['GET', '/usuarios', null],
        ];
        $status = array_map(static fn (array $p): int => api($p[0], $p[1], $p[2], como($gestor))['status'], $proibidos);
        afirmarIgual([403, 403, 403, 403], $status, 'gestor não altera cadastros nem vê usuários (403)');

        $ferias = ['tipo' => 'ferias', 'data_inicio' => dataDaqui(30), 'data_fim' => dataDaqui(34)];
        afirmarIgual(
            [201, 403, 403, 403],
            [
                api('POST', "/funcionarios/$colegaId/ausencias", $ferias, como($gestor))['status'],
                api('POST', "/funcionarios/$gestorId/ausencias", $ferias, como($gestor))['status'],
                api('POST', "/funcionarios/$foraId/ausencias", $ferias, como($gestor))['status'],
                api('POST', "/funcionarios/$colegaId/ausencias", $ferias, como($colega))['status'],
            ],
            'gestor registra férias da equipe; não as próprias, nem de fora; funcionário não registra',
        );
        api('POST', "/funcionarios/$foraId/ausencias", $ferias);
        $vistas = static fn (string $token): array => array_column(
            array_column(corpo(api('GET', '/ausencias?por_pagina=100', null, como($token)))['data'] ?? [], 'funcionario'),
            'id',
        );
        afirmar('o gestor não vê férias de outro departamento', !in_array($foraId, $vistas($gestor), true));
        afirmarIgual([$colegaId], array_values(array_unique($vistas($colega))), 'o funcionário vê só as próprias férias');
        afirmarIgual(404, api('GET', "/funcionarios/$foraId/ausencias", null, como($colega))['status'], 'as de outra pessoa respondem 404');

        $troca = api('PUT', '/auth/senha', ['senha_atual' => $senha, 'nova_senha' => 'Nova12345'], como($colega));
        afirmarIgual(204, $troca['status'], 'o funcionário troca a própria senha');
        afirmarIgual(200, api('GET', '/auth/me', null, como($colega))['status'], 'e continua logado');
    } finally {
        foreach ($criados as $id) {
            api('DELETE', '/usuarios/' . $id);
        }

        foreach ([$gestorId, $colegaId, $foraId] as $id) {
            apagar($id);
        }

        api('DELETE', '/departamentos/' . $outroDepartamento);
    }

    return 13;
}
