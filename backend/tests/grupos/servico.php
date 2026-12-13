<?php

declare(strict_types=1);

use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\FuncionarioRepository;
use App\Service\FuncionarioService;

/**
 * O serviço testado com o dublê de repositório: regra de negócio sem banco.
 * @return array{0: FuncionarioRepository, 1: FuncionarioService}
 */
function servicoDeTeste(): array
{
    $repositorio = new FuncionarioRepositoryEmMemoria();

    return [$repositorio, new FuncionarioService($repositorio, validadorDeTeste())];
}

function testeServico(): int
{
    $casos = 0;
    [$repositorio, $servico] = servicoDeTeste();
    $campos = static fn (Throwable $erro): array => $erro instanceof ValidationException ? $erro->fields() : [];

    afirmarIgual(0, $servico->listar()->total, 'lista vazia quando não há ninguém');
    $casos++;

    $maria = $servico->criar(dadosValidos());
    afirmarIgual(
        [1, 'Maria da Silva', '11144477735', 450_050, 'ativo'],
        [$maria->id(), $maria->nome(), $maria->cpf()->digitos(), $maria->salarioCentavos(), $maria->situacao()->value],
        'criar grava e devolve o funcionário com id, dados normalizados e situação ativa',
    );
    $casos++;
    afirmarIgual(1, $servico->listar()->total, 'e o funcionário passa a aparecer na lista');
    $casos++;

    $cpfRepetido = capturar(static fn () => $servico->criar(dadosValidos(['email' => 'outra@empresa.com.br'])));
    afirmarIgual(
        ['cpf' => 'Já existe um funcionário cadastrado com este CPF.'],
        $campos($cpfRepetido),
        'CPF repetido vira ValidationException no campo cpf',
    );
    $casos++;

    $emailRepetido = capturar(static fn () => $servico->criar(
        dadosValidos(['cpf' => '529.982.247-25', 'email' => 'MARIA@empresa.com.br']),
    ));
    afirmarIgual(
        ['email' => 'Já existe um funcionário cadastrado com este e-mail.'],
        $campos($emailRepetido),
        'e-mail repetido, mesmo em outra caixa, vira erro no campo email',
    );
    $casos++;
    afirmarIgual(1, $servico->listar()->total, 'e nada é gravado nas tentativas repetidas');
    $casos++;

    // Os duplicados convivem com os outros erros: o usuário corrige tudo de uma vez.
    $variosProblemas = capturar(static fn () => $servico->criar(dadosValidos(['nome' => '', 'rg' => '1'])));
    afirmarIgual(
        ['nome', 'rg', 'cpf', 'email'],
        array_keys($campos($variosProblemas)),
        'CPF e e-mail repetidos chegam junto com os campos inválidos',
    );
    $casos++;

    afirmarIgual('Maria da Silva', $servico->buscar(1)->nome(), 'buscar devolve o funcionário pelo id');
    $casos++;
    $ausente = capturar(static fn () => $servico->buscar(99));
    afirmar(
        'buscar id ausente vira NotFoundException',
        $ausente instanceof NotFoundException && $ausente->getMessage() === 'Funcionário não encontrado.',
    );
    $casos++;

    $antesDaValidacao = capturar(static fn () => $servico->atualizar(99, ['nome' => '']));
    afirmar('atualizar id ausente responde 404 antes de reclamar dos campos', $antesDaValidacao instanceof NotFoundException);
    $casos++;

    $alterada = $servico->atualizar(1, dadosValidos(['nome' => 'Maria Santos', 'situacao' => 'afastado']));
    afirmarIgual(
        ['Maria Santos', 'afastado'],
        [$alterada->nome(), $alterada->situacao()->value],
        'atualizar troca nome e situação, mantendo o próprio CPF e e-mail',
    );
    $casos++;
    afirmarIgual('Maria Santos', $repositorio->buscar(1)?->nome() ?? '', 'e a alteração é gravada no repositório');
    $casos++;

    $ana = $servico->criar(dadosValidos(['nome' => 'Ana Clara', 'cpf' => '529.982.247-25', 'email' => 'ana@empresa.com.br']));
    $roubo = capturar(static fn () => $servico->atualizar(
        (int) $ana->id(),
        dadosValidos(['nome' => 'Ana Clara', 'email' => 'ana@empresa.com.br']),
    ));
    afirmar('atualizar com o CPF de outro funcionário é recusado', isset($campos($roubo)['cpf']));
    $casos++;
    afirmarIgual('52998224725', $repositorio->buscar((int) $ana->id())?->cpf()->digitos() ?? '', 'e o CPF continua o original');
    $casos++;

    afirmarIgual(1, $servico->listar(['busca' => 'ana'])->total, 'listar aceita a busca da query string');
    $casos++;
    afirmarIgual(1, $servico->listar(['situacao' => 'afastado'])->total, 'e o filtro de situação');
    $casos++;
    $pagina = $servico->listar(['pagina' => '2', 'por_pagina' => '1']);
    afirmarIgual([1, 2, 1, 2], [count($pagina->itens), $pagina->pagina, $pagina->porPagina, $pagina->totalPaginas()], 'e a paginação');
    $casos++;

    $filtrosRuins = capturar(static fn () => $servico->listar([
        'pagina' => '0', 'por_pagina' => '101', 'situacao' => 'férias', 'busca' => ['a'],
    ]));
    afirmarIgual(
        ['busca', 'situacao', 'pagina', 'por_pagina'],
        array_keys($campos($filtrosRuins)),
        'parâmetros de listagem inválidos viram 422 por parâmetro',
    );
    $casos++;
    afirmar(
        'página com texto também é recusada',
        isset($campos(capturar(static fn () => $servico->listar(['pagina' => 'dois'])))['pagina']),
    );
    $casos++;

    // Desligamento: o cadastro fica, com situação e data.
    $semData = capturar(static fn () => $servico->desligar((int) $ana->id(), []));
    afirmar('desligar sem data é recusado no campo data_desligamento', isset($campos($semData)['data_desligamento']));
    $casos++;

    $desligada = $servico->desligar((int) $ana->id(), ['data_desligamento' => '2025-06-01']);
    afirmarIgual(
        ['desligado', '2025-06-01', 'Ana Clara'],
        [$desligada->situacao()->value, $desligada->dataDesligamento(), $repositorio->buscar((int) $ana->id())?->nome()],
        'desligar grava a situação e a data e mantém o cadastro',
    );
    $casos++;

    foreach ([
        'desligar de novo' => static fn () => $servico->desligar((int) $ana->id(), ['data_desligamento' => '2025-06-02']),
        'alterar' => static fn () => $servico->atualizar((int) $ana->id(), dadosValidos(['cpf' => '529.982.247-25', 'email' => 'ana@empresa.com.br'])),
        'excluir' => static fn () => $servico->remover((int) $ana->id()),
    ] as $acao => $tentativa) {
        $recusa = capturar($tentativa);
        afirmar(
            "$acao um funcionário desligado é um conflito (409)",
            $recusa instanceof ConflitoException && $recusa->codigo() === 'funcionario_desligado',
            'recebi ' . $recusa::class,
        );
        $casos++;
    }
    afirmar('e o desligado continua no repositório', $repositorio->buscar((int) $ana->id()) !== null);
    $casos++;

    $desligarAusente = capturar(static fn () => $servico->desligar(99, ['data_desligamento' => '2025-01-01']));
    afirmar('desligar id ausente vira NotFoundException', $desligarAusente instanceof NotFoundException);
    $casos++;

    $removerAusente = capturar(static fn () => $servico->remover(99));
    afirmar('remover id ausente vira NotFoundException', $removerAusente instanceof NotFoundException);
    $casos++;
    $servico->remover(1);
    afirmarIgual(null, $repositorio->buscar(1), 'remover tira da coleção o cadastro feito por engano');
    $casos++;

    return $casos;
}
