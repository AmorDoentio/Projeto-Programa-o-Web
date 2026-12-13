<?php

declare(strict_types=1);

/**
 * GET /painel: cada perfil recebe o próprio recorte e nada de salário.
 */
function testePainel(): int
{
    afirmarIgual(401, api('GET', '/painel', null, ['Cookie' => ''])['status'], 'painel sem sessão, 401');

    $marca = marcaNova();
    $equipe = (int) (corpo(api('POST', '/departamentos', ['nome' => "Painel $marca"]))['data']['id'] ?? 0);
    $gestorId = cadastrar(funcionario(['nome' => 'Gil Painel', 'departamento_id' => $equipe]));
    $colegaId = cadastrar(funcionario(['nome' => 'Fabi Painel', 'departamento_id' => $equipe]));
    $foraId = cadastrar(funcionario(['nome' => 'Rui Painel']));
    $criados = [];

    try {
        api('POST', "/funcionarios/$colegaId/ausencias", ['tipo' => 'ferias', 'data_inicio' => dataDaqui(0), 'data_fim' => dataDaqui(3)]);
        api('POST', "/funcionarios/$foraId/ausencias", ['tipo' => 'licenca_medica', 'data_inicio' => dataDaqui(0), 'data_fim' => dataDaqui(2)]);
        api('POST', "/funcionarios/$colegaId/ausencias", ['tipo' => 'ferias', 'data_inicio' => dataDaqui(60), 'data_fim' => dataDaqui(64)]);

        $senha = 'Teste1234';
        $novo = static function (string $perfil, int $funcionarioId) use ($senha, &$criados): string {
            $email = 'painel.' . bin2hex(random_bytes(4)) . '@empresa.com.br';
            $criados[] = (int) (corpo(api('POST', '/usuarios', ['email' => $email, 'senha' => $senha, 'perfil' => $perfil, 'funcionario_id' => $funcionarioId]))['data']['id'] ?? 0);

            return entrar($email, $senha);
        };
        $gestor = $novo('gestor', $gestorId);
        $colega = $novo('funcionario', $colegaId);

        $rh = api('GET', '/painel');
        $doRh = corpo($rh)['data'] ?? [];
        $linha = array_values(array_filter($doRh['por_departamento'] ?? [], static fn (array $d): bool => $d['id'] === $equipe))[0] ?? [];
        afirmarIgual(
            ['empresa', true, 2],
            [$doRh['escopo'] ?? '', array_key_exists('desligados', $doRh['contagens'] ?? []), $linha['ativos'] ?? -1],
            'RH: empresa inteira, com desligados e ativos por departamento',
        );

        afirmar('RH vê quem está ausente hoje', ($doRh['contagens']['ausentes_hoje'] ?? 0) >= 2);

        $resposta = api('GET', '/painel', null, como($gestor));
        $doGestor = corpo($resposta)['data'] ?? [];
        afirmarIgual(
            ['equipe', $equipe, 2, false, [], 1, 1],
            [
                $doGestor['escopo'] ?? '',
                $doGestor['departamento']['id'] ?? 0,
                $doGestor['contagens']['ativos'] ?? 0,
                array_key_exists('desligados', $doGestor['contagens'] ?? []),
                $doGestor['por_departamento'] ?? null,
                $doGestor['contagens']['ausentes_hoje'] ?? 0,
                $doGestor['contagens']['ausencias_agendadas'] ?? 0,
            ],
            'gestor: só a equipe (quem está fora do departamento não conta)',
        );
        afirmarIgual(
            [$colegaId],
            array_column(array_column($doGestor['ausentes_hoje'] ?? [], 'funcionario'), 'id'),
            'gestor vê só a equipe ausente hoje',
        );
        afirmar('o painel não traz salário', !str_contains($resposta['corpo'] . $rh['corpo'], 'salario'));

        $doColega = corpo(api('GET', '/painel', null, como($colega)))['data'] ?? [];
        afirmarIgual(
            ['pessoal', [$colegaId], [$colegaId], ['ausencias_agendadas' => 1]],
            [
                $doColega['escopo'] ?? '',
                array_column(array_column($doColega['ausentes_hoje'] ?? [], 'funcionario'), 'id'),
                array_column(array_column($doColega['proximas_ausencias'] ?? [], 'funcionario'), 'id'),
                $doColega['contagens'] ?? [],
            ],
            'funcionário: só as próprias férias',
        );
    } finally {
        foreach ($criados as $id) {
            api('DELETE', '/usuarios/' . $id);
        }

        foreach ([$gestorId, $colegaId, $foraId] as $id) {
            apagar($id);
        }

        api('DELETE', '/departamentos/' . $equipe);
    }

    return 7;
}
