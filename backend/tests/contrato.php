<?php

declare(strict_types=1);

use App\Domain\Cpf;
use App\Domain\Funcionario;
use App\Domain\Situacao;
use App\Repository\FiltroFuncionarios;
use App\Repository\FuncionarioRepository;

/**
 * Funcionário de teste com tudo preenchido; $troca muda só o que o caso precisa.
 *
 * Departamento 1 e cargo 1 (faixa larga) existem em bancoEmMemoria().
 *
 * @param array<string, mixed> $troca nome, cpf, email, situacao, data_desligamento...
 */
function funcionarioDeTeste(array $troca = []): Funcionario
{
    return new Funcionario(
        $troca['id'] ?? null,
        $troca['nome'] ?? 'Maria da Silva',
        new Cpf($troca['cpf'] ?? '111.444.777-35'),
        $troca['rg'] ?? 'MG-1234',
        $troca['data_nascimento'] ?? '1990-05-10',
        $troca['email'] ?? 'maria@empresa.com.br',
        $troca['telefone'] ?? '31987654321',
        $troca['departamento_id'] ?? 1,
        $troca['cargo_id'] ?? 1,
        $troca['salario_centavos'] ?? 450_050,
        $troca['data_admissao'] ?? '2020-01-15',
        $troca['situacao'] ?? Situacao::Ativo,
        $troca['data_desligamento'] ?? null,
    );
}

/**
 * O contrato de FuncionarioRepository, escrito uma vez e rodado contra as
 * duas implementações: PdoFuncionarioRepository (SQLite) e o dublê em memória.
 *
 * $onde entra no prefixo de cada asserção porque um dublê que mente sozinho
 * não prova nada: quando um caso falha, a mensagem diz qual lado quebrou.
 * O contrato é o da interface, não o do SQLite — por isso nada aqui fala de
 * INSERT, lastInsertId ou rowCount.
 */
function contrato(FuncionarioRepository $repositorio, string $onde): int
{
    $casos = 0;
    $nomes = static fn (array $itens): array => array_map(static fn (Funcionario $f): string => $f->nome(), $itens);

    $vazia = $repositorio->listar(new FiltroFuncionarios());
    afirmarIgual([[], 0], [$vazia->itens, $vazia->total], "[$onde] a coleção começa vazia");
    $casos++;

    $maria = $repositorio->criar(funcionarioDeTeste());

    afirmar("[$onde] criar devolve o funcionário com o id gravado", $maria->id() !== null);
    $casos++;

    $lido = $repositorio->buscar((int) $maria->id());
    afirmarIgual(
        ['Maria da Silva', '11144477735', 'MG-1234', '1990-05-10', 'maria@empresa.com.br', '31987654321', 1, 1, 450_050, '2020-01-15', 'ativo', null],
        $lido === null ? [] : [
            $lido->nome(), $lido->cpf()->digitos(), $lido->rg(), $lido->dataNascimento(), $lido->email(),
            $lido->telefone(), $lido->departamentoId(), $lido->cargoId(), $lido->salarioCentavos(), $lido->dataAdmissao(), $lido->situacao()->value,
            $lido->dataDesligamento(),
        ],
        "[$onde] buscar devolve todos os campos como foram gravados",
    );
    $casos++;
    afirmarIgual(null, $repositorio->buscar(99), "[$onde] buscar de id ausente devolve null");
    $casos++;
    afirmarIgual(
        (int) $maria->id(),
        $repositorio->buscarPorCpf('11144477735')?->id(),
        "[$onde] buscarPorCpf acha pelo CPF só com dígitos",
    );
    $casos++;
    afirmarIgual(null, $repositorio->buscarPorCpf('52998224725'), "[$onde] buscarPorCpf de CPF ausente devolve null");
    $casos++;
    afirmarIgual(
        (int) $maria->id(),
        $repositorio->buscarPorEmail('MARIA@Empresa.com.br')?->id(),
        "[$onde] buscarPorEmail não diferencia maiúsculas",
    );
    $casos++;

    $repositorio->criar(funcionarioDeTeste([
        'nome' => 'Zeca Prado', 'cpf' => '52998224725', 'email' => 'zeca@empresa.com.br',
        'situacao' => Situacao::Afastado, 'departamento_id' => 2,
    ]));
    $repositorio->criar(funcionarioDeTeste([
        'nome' => 'ana Clara', 'cpf' => '12345678909', 'email' => 'ana@empresa.com.br', 'cargo_id' => 2,
    ]));
    $repositorio->criar(funcionarioDeTeste([
        'nome' => 'Álvaro Júnior', 'cpf' => '39053344705', 'email' => 'alvaro@empresa.com.br',
    ]));

    afirmarIgual(
        ['Álvaro Júnior', 'ana Clara', 'Maria da Silva', 'Zeca Prado'],
        $nomes($repositorio->listar(new FiltroFuncionarios())->itens),
        "[$onde] listar ordena por nome sem diferenciar acentos nem maiúsculas",
    );
    $casos++;
    afirmar(
        "[$onde] listar devolve Funcionario, não array",
        $repositorio->listar(new FiltroFuncionarios())->itens[0] instanceof Funcionario,
    );
    $casos++;

    afirmarIgual(
        ['Álvaro Júnior'],
        $nomes($repositorio->listar(new FiltroFuncionarios('ALVARO'))->itens),
        "[$onde] a busca por nome ignora acentos e maiúsculas",
    );
    $casos++;
    afirmarIgual(
        ['Zeca Prado'],
        $nomes($repositorio->listar(new FiltroFuncionarios('529.982'))->itens),
        "[$onde] a busca só com números procura no CPF, com ou sem máscara",
    );
    $casos++;
    afirmarIgual(
        [],
        $nomes($repositorio->listar(new FiltroFuncionarios('100%'))->itens),
        "[$onde] % na busca é texto, não curinga",
    );
    $casos++;
    afirmarIgual(
        ['Zeca Prado'],
        $nomes($repositorio->listar(new FiltroFuncionarios('', Situacao::Afastado))->itens),
        "[$onde] o filtro de situação traz só os afastados",
    );
    $casos++;

    afirmarIgual(
        ['Zeca Prado'],
        $nomes($repositorio->listar(new FiltroFuncionarios('', null, 1, 10, 2))->itens),
        "[$onde] o filtro de departamento traz só os do departamento",
    );
    $casos++;
    afirmarIgual(
        ['ana Clara'],
        $nomes($repositorio->listar(new FiltroFuncionarios('', null, 1, 10, null, 2))->itens),
        "[$onde] o filtro de cargo traz só os do cargo",
    );
    $casos++;
    afirmarIgual(
        [1, 2],
        [$repositorio->buscar(3)?->departamentoId(), $repositorio->buscar(3)?->cargoId()],
        "[$onde] departamento e cargo são gravados e lidos de volta",
    );
    $casos++;

    $pagina2 = $repositorio->listar(new FiltroFuncionarios('', null, 2, 3));
    afirmarIgual(
        [['Zeca Prado'], 4, 2],
        [$nomes($pagina2->itens), $pagina2->total, $pagina2->totalPaginas()],
        "[$onde] a paginação corta a lista e conta o total do filtro",
    );
    $casos++;
    afirmarIgual(
        [[], 4],
        [$repositorio->listar(new FiltroFuncionarios('', null, 9, 3))->itens, $repositorio->listar(new FiltroFuncionarios('', null, 9, 3))->total],
        "[$onde] página além do fim vem vazia, com o total certo",
    );
    $casos++;

    $alterado = funcionarioDeTeste(['id' => (int) $maria->id(), 'nome' => 'Maria Santos', 'salario_centavos' => 500_000]);
    afirmarIgual(true, $repositorio->atualizar($alterado), "[$onde] atualizar de id existente devolve true");
    $casos++;
    afirmarIgual(
        ['Maria Santos', 500_000],
        [$repositorio->buscar((int) $maria->id())?->nome(), $repositorio->buscar((int) $maria->id())?->salarioCentavos()],
        "[$onde] e a alteração fica gravada",
    );
    $casos++;
    afirmarIgual(
        ['Maria Santos'],
        $nomes($repositorio->listar(new FiltroFuncionarios('santos'))->itens),
        "[$onde] e a busca acha o nome novo",
    );
    $casos++;

    $desligado = $repositorio->buscar((int) $maria->id())?->desligar('2025-06-30');
    $repositorio->atualizar($desligado);
    afirmarIgual(
        ['desligado', '2025-06-30'],
        [$repositorio->buscar((int) $maria->id())?->situacao()->value, $repositorio->buscar((int) $maria->id())?->dataDesligamento()],
        "[$onde] o desligamento grava a situação e a data",
    );
    $casos++;

    afirmarIgual(false, $repositorio->atualizar(funcionarioDeTeste(['id' => 99, 'cpf' => '86288366757', 'email' => 'x@y.com'])), "[$onde] atualizar de id ausente devolve false");
    $casos++;
    afirmarIgual(4, $repositorio->listar(new FiltroFuncionarios())->total, "[$onde] e atualizar de id ausente não cria ninguém");
    $casos++;

    afirmarIgual(true, $repositorio->remover((int) $maria->id()), "[$onde] remover de id existente devolve true");
    $casos++;
    afirmarIgual(null, $repositorio->buscar((int) $maria->id()), "[$onde] e o funcionário some");
    $casos++;
    afirmarIgual(false, $repositorio->remover((int) $maria->id()), "[$onde] remover repetido devolve false");
    $casos++;

    $cpfRepetido = capturar(static fn (): Funcionario => $repositorio->criar(
        funcionarioDeTeste(['cpf' => '52998224725', 'email' => 'outra@empresa.com.br']),
    ));
    afirmar(
        "[$onde] criar com CPF repetido recusa em vez de sobrescrever",
        $cpfRepetido instanceof PDOException && str_contains($cpfRepetido->getMessage(), 'cpf'),
        'recebi ' . $cpfRepetido::class . ': ' . $cpfRepetido->getMessage(),
    );
    $casos++;

    $emailRepetido = capturar(static fn (): Funcionario => $repositorio->criar(
        funcionarioDeTeste(['cpf' => '86288366757', 'email' => 'ZECA@empresa.com.br']),
    ));
    afirmar(
        "[$onde] criar com e-mail repetido (outra caixa) também recusa",
        $emailRepetido instanceof PDOException && str_contains($emailRepetido->getMessage(), 'email'),
        'recebi ' . $emailRepetido::class . ': ' . $emailRepetido->getMessage(),
    );
    $casos++;

    return $casos;
}
