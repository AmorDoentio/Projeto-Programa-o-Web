<?php

declare(strict_types=1);

use App\Domain\CadastroValidator;
use App\Domain\Situacao;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\PdoCargoRepository;
use App\Repository\PdoDepartamentoRepository;
use App\Repository\PdoFuncionarioRepository;
use App\Service\CargoService;
use App\Service\DepartamentoService;

/**
 * Departamentos e cargos: validação, nome único sem diferenciar maiúsculas,
 * exclusão bloqueada quando há vínculo e faixa salarial protegida.
 * Roda contra o SQLite em memória, porque as regras de vínculo dependem das
 * contagens feitas no banco.
 */
function testeCadastros(): int
{
    $casos = 0;
    $validador = new CadastroValidator();
    $campos = static fn (Throwable $erro): array => $erro instanceof ValidationException ? $erro->fields() : [];

    // --- validação de departamento
    afirmarIgual(
        ['nome' => 'O nome do departamento é obrigatório.'],
        $validador->validarDepartamento([])->erros(),
        'departamento sem nome',
    );
    $casos++;
    afirmarIgual(
        ['nome' => 'O nome do departamento deve ter entre 2 e 80 caracteres.'],
        $validador->validarDepartamento(['nome' => 'A'])->erros(),
        'departamento com nome curto',
    );
    $casos++;
    afirmarIgual(
        ['nome' => 'O nome do departamento contém caracteres inválidos.'],
        $validador->validarDepartamento(['nome' => 'RH <script>'])->erros(),
        'departamento com caracteres inválidos',
    );
    $casos++;
    afirmarIgual(
        ['descricao' => 'A descrição deve ter no máximo 255 caracteres.'],
        $validador->validarDepartamento(['nome' => 'Financeiro', 'descricao' => str_repeat('a', 256)])->erros(),
        'descrição longa demais',
    );
    $casos++;
    afirmarIgual(
        ['nome' => 'Pesquisa & Desenvolvimento', 'descricao' => ''],
        $validador->validarDepartamento(['nome' => '  Pesquisa   &  Desenvolvimento '])->dados(),
        'nome do departamento normalizado (espaços) e descrição opcional',
    );
    $casos++;

    // --- validação de cargo
    afirmarIgual(
        [
            'nome' => 'O nome do cargo é obrigatório.',
            'salario_minimo' => 'O salário mínimo é obrigatório.',
            'salario_maximo' => 'O salário máximo é obrigatório.',
        ],
        $validador->validarCargo([])->erros(),
        'cargo vazio aponta os três campos',
    );
    $casos++;
    afirmarIgual(
        ['salario_maximo' => 'O salário máximo não pode ser menor que o mínimo.'],
        $validador->validarCargo(['nome' => 'Analista', 'salario_minimo' => 5000, 'salario_maximo' => '4999.99'])->erros(),
        'faixa invertida',
    );
    $casos++;
    afirmarIgual(
        ['salario_minimo' => 'O salário mínimo deve ter no máximo duas casas decimais.'],
        $validador->validarCargo(['nome' => 'Analista', 'salario_minimo' => '10.555', 'salario_maximo' => 20])->erros(),
        'salário mínimo com três casas',
    );
    $casos++;
    afirmarIgual(
        ['nome' => 'Analista', 'salario_minimo_centavos' => 350_000, 'salario_maximo_centavos' => 350_000],
        $validador->validarCargo(['nome' => 'Analista', 'salario_minimo' => '3500', 'salario_maximo' => 3500.0])->dados(),
        'faixa de um valor só é aceita e vira centavos',
    );
    $casos++;

    // --- serviço de departamentos
    $pdo = bancoEmMemoria(false);
    $departamentos = new DepartamentoService(new PdoDepartamentoRepository($pdo));
    $cargos = new CargoService(new PdoCargoRepository($pdo));
    $funcionarios = new PdoFuncionarioRepository($pdo);

    $financeiro = $departamentos->criar(['nome' => 'Financeiro', 'descricao' => 'Contas e folha']);
    $ti = $departamentos->criar(['nome' => 'Tecnologia']);
    afirmarIgual([1, 'Financeiro', 'Contas e folha'], [$financeiro->id, $financeiro->nome, $financeiro->descricao], 'cria departamento');
    $casos++;

    afirmarIgual(
        ['nome' => 'Já existe um departamento com este nome.'],
        $campos(capturar(static fn () => $departamentos->criar(['nome' => 'FINANCEIRO']))),
        'nome de departamento repetido, sem diferenciar maiúsculas',
    );
    $casos++;
    afirmarIgual(
        ['nome' => 'Já existe um departamento com este nome.'],
        $campos(capturar(static fn () => $departamentos->atualizar($ti->id, ['nome' => 'financeiro']))),
        'renomear para o nome de outro departamento também é recusado',
    );
    $casos++;
    afirmarIgual(
        'Financeiro e Contabilidade',
        $departamentos->atualizar($financeiro->id, ['nome' => 'Financeiro e Contabilidade'])->nome,
        'renomear o próprio departamento funciona',
    );
    $casos++;
    afirmarIgual(
        'financeiro e contabilidade',
        $departamentos->atualizar($financeiro->id, ['nome' => 'financeiro e contabilidade'])->nome,
        'e mudar só as maiúsculas do próprio nome não conta como repetido',
    );
    $casos++;
    afirmar(
        'buscar departamento inexistente dá 404',
        capturar(static fn () => $departamentos->buscar(99)) instanceof NotFoundException,
    );
    $casos++;

    // --- serviço de cargos
    $analista = $cargos->criar(['nome' => 'Analista', 'salario_minimo' => 3000, 'salario_maximo' => 6000]);
    $gerente = $cargos->criar(['nome' => 'Gerente', 'salario_minimo' => 8000, 'salario_maximo' => 15000]);
    afirmarIgual(
        [1, 300_000, 600_000],
        [$analista->id, $analista->salarioMinimoCentavos, $analista->salarioMaximoCentavos],
        'cria cargo com faixa em centavos',
    );
    $casos++;
    afirmarIgual(
        ['nome' => 'Já existe um cargo com este nome.'],
        $campos(capturar(static fn () => $cargos->criar(['nome' => 'analista', 'salario_minimo' => 1, 'salario_maximo' => 2]))),
        'nome de cargo repetido',
    );
    $casos++;

    // Funcionários vinculados: dois ativos no Analista e um desligado no Gerente.
    $funcionarios->criar(funcionarioDeTeste(['departamento_id' => $ti->id, 'cargo_id' => $analista->id, 'salario_centavos' => 350_000]));
    $funcionarios->criar(funcionarioDeTeste([
        'cpf' => '529.982.247-25', 'email' => 'jose@empresa.com.br',
        'departamento_id' => $ti->id, 'cargo_id' => $analista->id, 'salario_centavos' => 580_000,
    ]));
    $funcionarios->criar(funcionarioDeTeste([
        'cpf' => '390.533.447-05', 'email' => 'ex@empresa.com.br',
        'departamento_id' => $financeiro->id, 'cargo_id' => $gerente->id, 'salario_centavos' => 900_000,
        'situacao' => Situacao::Desligado, 'data_desligamento' => '2024-01-31',
    ]));

    [, $ativosPorDepartamento] = $departamentos->listar();
    afirmarIgual([$ti->id => 2], $ativosPorDepartamento, 'contagem de ativos por departamento ignora desligados');
    $casos++;
    [$todosCargos, $ativosPorCargo] = $cargos->listar();
    afirmarIgual(
        [['Analista', 'Gerente'], [$analista->id => 2]],
        [array_map(static fn ($c) => $c->nome, $todosCargos), $ativosPorCargo],
        'lista de cargos em ordem alfabética, com ativos por cargo',
    );
    $casos++;

    $conflito = capturar(static fn () => $cargos->atualizar(
        $analista->id,
        ['nome' => 'Analista', 'salario_minimo' => 4000, 'salario_maximo' => 5000],
    ));
    afirmarIgual(
        ['faixa_salarial_em_uso', 'A nova faixa deixaria 2 funcionários ativos ou afastados fora dela. Ajuste esses salários antes de mudar a faixa.'],
        [$conflito instanceof ConflitoException ? $conflito->codigo() : null, $conflito->getMessage()],
        'faixa nova que deixa ativos de fora é recusada',
    );
    $casos++;
    $conflito = capturar(static fn () => $cargos->atualizar(
        $analista->id,
        ['nome' => 'Analista', 'salario_minimo' => 3500, 'salario_maximo' => 5000],
    ));
    afirmarContem('deixaria 1 funcionário ativo ou afastado fora dela', $conflito->getMessage(), 'no singular quando é um só');
    $casos++;

    $ampliado = $cargos->atualizar($analista->id, ['nome' => 'Analista de Sistemas', 'salario_minimo' => 3500, 'salario_maximo' => 5800]);
    afirmarIgual(
        ['Analista de Sistemas', 350_000, 580_000],
        [$ampliado->nome, $ampliado->salarioMinimoCentavos, $ampliado->salarioMaximoCentavos],
        'faixa que ainda cobre todos os ativos (limites inclusive) é aceita',
    );
    $casos++;
    afirmarIgual(
        800_000,
        $cargos->atualizar($gerente->id, ['nome' => 'Gerente', 'salario_minimo' => 8000, 'salario_maximo' => 8000])->salarioMaximoCentavos,
        'desligado não prende a faixa do cargo',
    );
    $casos++;

    // --- exclusão
    $conflito = capturar(static fn () => $departamentos->remover($ti->id));
    afirmarIgual(
        ['departamento_em_uso', 'Não é possível excluir: há 2 funcionários vinculados a este departamento (contando os desligados, que ficam no histórico).'],
        [$conflito instanceof ConflitoException ? $conflito->codigo() : null, $conflito->getMessage()],
        'departamento com funcionários não é excluído',
    );
    $casos++;
    $conflito = capturar(static fn () => $departamentos->remover($financeiro->id));
    afirmarContem('há 1 funcionário vinculado a este departamento', $conflito->getMessage(), 'nem com um desligado só (histórico)');
    $casos++;
    $conflito = capturar(static fn () => $cargos->remover($gerente->id));
    afirmarIgual(
        'cargo_em_uso',
        $conflito instanceof ConflitoException ? $conflito->codigo() : null,
        'cargo com funcionário (mesmo desligado) não é excluído',
    );
    $casos++;

    $vazio = $departamentos->criar(['nome' => 'Jurídico']);
    $departamentos->remover($vazio->id);
    afirmar(
        'departamento sem vínculo é excluído',
        capturar(static fn () => $departamentos->buscar($vazio->id)) instanceof NotFoundException,
    );
    $casos++;
    $cargoVazio = $cargos->criar(['nome' => 'Estagiário', 'salario_minimo' => 1000, 'salario_maximo' => 2000]);
    $cargos->remover($cargoVazio->id);
    afirmar(
        'cargo sem vínculo é excluído',
        capturar(static fn () => $cargos->remover($cargoVazio->id)) instanceof NotFoundException,
    );
    $casos++;

    return $casos;
}
