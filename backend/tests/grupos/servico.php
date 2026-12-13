<?php

declare(strict_types=1);

use App\Domain\Cargo;
use App\Domain\Departamento;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\FuncionarioRepository;
use App\Service\FuncionarioService;

/**
 * O serviço testado com o dublê de repositório: regra de negócio sem banco.
 * O terceiro item é o dublê de ausências, para os testes de admissão e
 * desligamento com férias registradas.
 * @return array{0: FuncionarioRepository, 1: FuncionarioService, 2: AusenciaRepositoryEmMemoria}
 */
function servicoDeTeste(): array
{
    $ausencias = new AusenciaRepositoryEmMemoria();
    $repositorio = new FuncionarioRepositoryEmMemoria();
    $departamentos = new DepartamentoRepositoryEmMemoria([
        1 => new Departamento(1, 'Financeiro'),
        2 => new Departamento(2, 'Tecnologia'),
    ]);
    $cargos = new CargoRepositoryEmMemoria([
        1 => new Cargo(1, 'Analista', 300_000, 600_000),
        2 => new Cargo(2, 'Gerente', 800_000, 1_500_000),
    ]);

    return [
        $repositorio,
        new FuncionarioService($repositorio, validadorDeTeste(), $departamentos, $cargos, $ausencias, '2025-06-15'),
        $ausencias,
    ];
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

    $vinculos = capturar(static fn () => $servico->criar(dadosValidos([
        'cpf' => '529.982.247-25', 'email' => 'novo@empresa.com.br', 'departamento_id' => 9, 'cargo_id' => 9,
    ])));
    afirmarIgual(
        ['departamento_id' => 'O departamento selecionado não existe.', 'cargo_id' => 'O cargo selecionado não existe.'],
        $campos($vinculos),
        'departamento e cargo inexistentes são recusados',
    );
    $casos++;

    $foraDaFaixa = capturar(static fn () => $servico->criar(dadosValidos([
        'cpf' => '529.982.247-25', 'email' => 'novo@empresa.com.br', 'cargo_id' => 2,
    ])));
    afirmarIgual(
        ['salario' => 'Para o cargo Gerente, o salário deve estar entre R$ 8.000,00 e R$ 15.000,00.'],
        $campos($foraDaFaixa),
        'salário fora da faixa do cargo é recusado com a faixa na mensagem',
    );
    $casos++;

    afirmarIgual(
        ['departamentos' => [1 => 'Financeiro', 2 => 'Tecnologia'], 'cargos' => [1 => 'Analista', 2 => 'Gerente']],
        $servico->rotulos(),
        'rotulos dá o nome de cada departamento e cargo pelo id',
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

    $alterada = $servico->atualizar(1, dadosValidos([
        'nome' => 'Maria Santos', 'situacao' => 'afastado', 'departamento_id' => '2', 'cargo_id' => '2', 'salario' => '9000',
    ]));
    afirmarIgual(
        ['Maria Santos', 'afastado', 2, 2, 900_000],
        [$alterada->nome(), $alterada->situacao()->value, $alterada->departamentoId(), $alterada->cargoId(), $alterada->salarioCentavos()],
        'atualizar troca nome, situação, departamento, cargo e salário (dentro da nova faixa)',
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
    afirmarIgual(
        [1, 1],
        [$servico->listar(['departamento_id' => '2'])->total, $servico->listar(['cargo_id' => '1'])->total],
        'e os filtros de departamento e cargo',
    );
    $casos++;
    $pagina = $servico->listar(['pagina' => '2', 'por_pagina' => '1']);
    afirmarIgual([1, 2, 1, 2], [count($pagina->itens), $pagina->pagina, $pagina->porPagina, $pagina->totalPaginas()], 'e a paginação');
    $casos++;

    $filtrosRuins = capturar(static fn () => $servico->listar([
        'pagina' => '0', 'por_pagina' => '101', 'situacao' => 'férias', 'busca' => ['a'], 'departamento_id' => 'x', 'cargo_id' => '0',
    ]));
    afirmarIgual(
        ['busca', 'situacao', 'pagina', 'por_pagina', 'departamento_id', 'cargo_id'],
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
