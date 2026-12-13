<?php

declare(strict_types=1);

use App\Domain\Ausencia;
use App\Domain\AusenciaValidator;
use App\Domain\Situacao;
use App\Domain\TipoAusencia;
use App\Exception\ConflitoException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\AusenciaPresenter;
use App\Http\ErrorHandler;
use App\Repository\PdoAusenciaRepository;
use App\Repository\PdoFuncionarioRepository;
use App\Service\AusenciaService;

/**
 * Férias e afastamentos: formato (validador), regras que dependem do
 * funcionário (serviço contra o SQLite em memória), os gatilhos do banco e
 * a ligação com admissão e desligamento no FuncionarioService.
 * "Hoje" é 15/06/2025, como no resto da suíte.
 */
function testeAusencias(): int
{
    $casos = 0;
    $caso = static function (mixed $esperado, mixed $recebido, string $descricao) use (&$casos): void {
        afirmarIgual($esperado, $recebido, $descricao);
        $casos++;
    };
    $campos = static fn (Throwable $erro): array => $erro instanceof ValidationException ? $erro->fields() : [];
    $ferias = static fn (string $inicio, string $fim, array $troca = []): array
        => $troca + ['tipo' => 'ferias', 'data_inicio' => $inicio, 'data_fim' => $fim];

    // --- validador
    $validador = new AusenciaValidator(hojeDeTeste());
    $caso(
        [
            'tipo' => 'Selecione o tipo de ausência.',
            'data_inicio' => 'A data de início é obrigatória.',
            'data_fim' => 'A data de fim é obrigatória.',
        ],
        $validador->validar([])->erros(),
        'ausência vazia aponta tipo e as duas datas',
    );
    $caso(
        ['tipo' => 'O tipo deve ser "ferias", "licenca_medica", "licenca_maternidade", "licenca_paternidade", "outro".'],
        $validador->validar($ferias('2025-07-01', '2025-07-10', ['tipo' => 'folga']))->erros(),
        'tipo desconhecido',
    );
    $caso(
        ['data_inicio' => 'A data de início é inválida. Use o formato AAAA-MM-DD.'],
        $validador->validar($ferias('2025-02-29', '2025-03-10'))->erros(),
        'data inexistente',
    );
    $caso(
        ['data_fim' => 'A data de fim não pode ser anterior à data de início.'],
        $validador->validar($ferias('2025-07-10', '2025-07-09'))->erros(),
        'fim antes do início',
    );
    $caso([], $validador->validar($ferias('2025-07-01', '2025-07-30'))->erros(), 'férias de 30 dias (limite) são aceitas');
    $caso(
        ['data_fim' => 'As férias podem ter no máximo 30 dias por período (este tem 31).'],
        $validador->validar($ferias('2025-07-01', '2025-07-31'))->erros(),
        'férias de 31 dias são recusadas',
    );
    $caso(
        [],
        $validador->validar(['tipo' => 'licenca_maternidade', 'data_inicio' => '2025-07-01', 'data_fim' => '2025-12-27'])->erros(),
        'licença de 180 dias é aceita',
    );
    $caso(
        ['data_fim' => 'Um afastamento pode ter no máximo 365 dias por registro (este tem 366).'],
        $validador->validar(['tipo' => 'outro', 'data_inicio' => '2025-01-01', 'data_fim' => '2026-01-01'])->erros(),
        'afastamento acima de um ano',
    );
    $caso(
        ['data_inicio' => 'A data de início pode ser de no máximo um ano a partir de hoje.'],
        $validador->validar($ferias('2026-06-16', '2026-06-20'))->erros(),
        'início a mais de um ano de hoje (data digitada errada)',
    );
    $caso([], $validador->validar($ferias('2026-06-15', '2026-06-20'))->erros(), 'exatamente um ano à frente ainda vale');
    $caso(
        ['observacao' => 'A observação deve ter no máximo 255 caracteres.'],
        $validador->validar($ferias('2025-07-01', '2025-07-02', ['observacao' => str_repeat('x', 256)]))->erros(),
        'observação longa',
    );
    $caso(
        ['data_inicio' => 'O campo data_inicio deve ser um texto.'],
        $validador->validar($ferias('', '2025-07-02', ['data_inicio' => 20250701]))->erros(),
        'data como número é recusada pelo tipo',
    );

    // --- entidade
    $ausencia = new Ausencia(1, 1, TipoAusencia::Ferias, '2025-06-10', '2025-06-20');
    $caso(
        [11, 'agendada', 'em_andamento', 'em_andamento', 'concluida'],
        [
            $ausencia->dias(),
            $ausencia->situacaoEm('2025-06-09'),
            $ausencia->situacaoEm('2025-06-10'),
            $ausencia->situacaoEm('2025-06-20'),
            $ausencia->situacaoEm('2025-06-21'),
        ],
        'dias com as duas pontas incluídas e situação em relação a hoje',
    );
    $caso('Férias de 10/06/2025 a 20/06/2025', $ausencia->descricao(), 'descrição usada nas mensagens');

    // --- serviço contra o SQLite
    $pdo = bancoEmMemoria();
    $funcionarios = new PdoFuncionarioRepository($pdo);
    $repositorio = new PdoAusenciaRepository($pdo);
    $servico = new AusenciaService($repositorio, $funcionarios, $validador);
    $maria = $funcionarios->criar(funcionarioDeTeste());
    $jose = $funcionarios->criar(funcionarioDeTeste([
        'nome' => 'José Souza', 'cpf' => '529.982.247-25', 'email' => 'jose@empresa.com.br',
    ]));
    $mariaId = (int) $maria->id();

    $julho = $servico->criar($mariaId, $ferias('2025-07-01', '2025-07-15', ['observacao' => '  Primeiro   período ']));
    $caso(
        [1, 'Maria da Silva', 15, 'Primeiro período'],
        [$julho->id, $julho->funcionarioNome, $julho->dias(), $julho->observacao],
        'cria férias com o nome do funcionário e a observação normalizada',
    );
    $caso(
        ['data_inicio' => 'A ausência não pode começar antes da admissão (15/01/2020).'],
        $campos(capturar(static fn () => $servico->criar($mariaId, $ferias('2020-01-10', '2020-01-20')))),
        'não começa antes da admissão',
    );
    $caso(
        ['data_inicio' => 'O período se sobrepõe a outra ausência: Férias de 01/07/2025 a 15/07/2025.'],
        $campos(capturar(static fn () => $servico->criar(
            $mariaId,
            ['tipo' => 'licenca_medica', 'data_inicio' => '2025-07-15', 'data_fim' => '2025-07-16'],
        ))),
        'não se sobrepõe a outra (nem num único dia)',
    );
    $servico->criar($mariaId, ['tipo' => 'licenca_medica', 'data_inicio' => '2025-07-16', 'data_fim' => '2025-07-16']);
    $caso(2, $servico->listarDoFuncionario($mariaId)->total, 'o dia seguinte ao fim já é livre');
    $servico->criar((int) $jose->id(), $ferias('2025-07-01', '2025-07-15'));
    $caso(1, $servico->listarDoFuncionario((int) $jose->id())->total, 'o mesmo período vale para outro funcionário');

    $caso(
        $julho->dataFim,
        $servico->atualizar((int) $julho->id, $ferias('2025-07-02', '2025-07-15'))->dataFim,
        'editar sem mudar de lugar não conflita com ela mesma',
    );
    $caso(
        ['data_inicio' => 'O período se sobrepõe a outra ausência: Licença médica de 16/07/2025 a 16/07/2025.'],
        $campos(capturar(static fn () => $servico->atualizar((int) $julho->id, $ferias('2025-07-02', '2025-07-16')))),
        'mas esticar sobre a vizinha é recusado',
    );
    afirmar('ausência inexistente dá 404', capturar(static fn () => $servico->buscar(99)) instanceof NotFoundException);
    $casos++;
    afirmar(
        'funcionário inexistente dá 404',
        capturar(static fn () => $servico->criar(99, $ferias('2025-07-01', '2025-07-02'))) instanceof NotFoundException,
    );
    $casos++;

    // Filtros da listagem, com hoje = 15/06/2025.
    $servico->criar($mariaId, ['tipo' => 'outro', 'data_inicio' => '2025-06-10', 'data_fim' => '2025-06-15']);
    $servico->criar($mariaId, ['tipo' => 'licenca_medica', 'data_inicio' => '2025-03-01', 'data_fim' => '2025-03-03']);
    $datas = static fn (array $parametros): array => array_map(
        static fn (Ausencia $a): string => $a->dataInicio,
        $servico->listarDoFuncionario($mariaId, $parametros)->itens,
    );
    $caso(['2025-07-16', '2025-07-02', '2025-06-10', '2025-03-01'], $datas([]), 'sem filtro: mais recentes primeiro');
    $caso(['2025-06-10', '2025-07-02', '2025-07-16'], $datas(['situacao' => 'atuais']), 'atuais: em andamento e agendadas, a próxima primeiro');
    $caso(['2025-06-10'], $datas(['situacao' => 'em_andamento']), 'em andamento hoje (último dia incluído)');
    $caso(['2025-03-01'], $datas(['situacao' => 'concluida']), 'concluídas');
    $caso(['2025-07-16', '2025-03-01'], $datas(['tipo' => 'licenca_medica']), 'por tipo');
    $caso(
        ['situacao', 'pagina'],
        array_keys($campos(capturar(static fn () => $servico->listar(['situacao' => 'futura', 'pagina' => '0'])))),
        'filtros inválidos respondem por parâmetro',
    );
    $caso(
        [$mariaId => '2025-06-10'],
        array_map(static fn (Ausencia $a): string => $a->dataInicio, $repositorio->emAndamento([$mariaId, (int) $jose->id()], '2025-06-15')),
        'emAndamento devolve, por funcionário, a ausência de hoje',
    );

    $caso(
        ['id', 'funcionario', 'tipo', 'tipo_rotulo', 'data_inicio', 'data_fim', 'dias', 'situacao', 'observacao'],
        array_keys(AusenciaPresenter::toArray($julho, '2025-06-15')),
        'contrato JSON da ausência',
    );

    // --- banco: gatilho de sobreposição, CHECK de 30 dias e exclusão em cascata
    $inserir = static fn (string $tipo, string $inicio, string $fim) => $pdo->exec(
        "INSERT INTO ausencias (funcionario_id, tipo, data_inicio, data_fim) VALUES ($mariaId, '$tipo', '$inicio', '$fim')",
    );
    $sobreposta = capturar(static fn () => $inserir('outro', '2025-07-10', '2025-07-10'));
    afirmarContem('ausencia_sobreposta', $sobreposta->getMessage(), 'o gatilho do banco recusa sobreposição');
    $casos++;
    $resposta = (new ErrorHandler())->toResponse($sobreposta);
    $caso([409, 'ausencia_sobreposta'], [$resposta->status, $resposta->body['error']['code'] ?? ''], 'e o ErrorHandler a traduz em 409');
    afirmar('o banco recusa férias de 31 dias', capturar(static fn () => $inserir('ferias', '2025-09-01', '2025-10-01')) instanceof PDOException);
    $casos++;
    afirmar(
        'e um UPDATE que crie sobreposição',
        capturar(static fn () => $pdo->exec("UPDATE ausencias SET data_fim = '2025-07-20' WHERE id = 1")) instanceof PDOException,
    );
    $casos++;
    $funcionarios->remover((int) $jose->id());
    $caso(
        0,
        (int) $pdo->query('SELECT COUNT(*) FROM ausencias WHERE funcionario_id = ' . (int) $jose->id())->fetchColumn(),
        'excluir o cadastro feito por engano leva as ausências junto',
    );

    // --- desligado não recebe nem altera
    $funcionarios->atualizar($maria->desligar('2025-08-01'));
    $conflitos = [
        'criar' => static fn () => $servico->criar($mariaId, $ferias('2025-07-20', '2025-07-21')),
        'alterar' => static fn () => $servico->atualizar((int) $julho->id, $ferias('2025-07-02', '2025-07-14')),
        'excluir' => static fn () => $servico->remover((int) $julho->id),
    ];

    foreach ($conflitos as $acao => $executar) {
        $erro = capturar($executar);
        $caso('funcionario_desligado', $erro instanceof ConflitoException ? $erro->codigo() : $erro::class, "desligado: $acao ausência dá 409");
    }

    return $casos + testeAusenciasNoFuncionario();
}

/**
 * Admissão e desligamento conferem as ausências já registradas.
 */
function testeAusenciasNoFuncionario(): int
{
    $casos = 0;
    [, $servico, $ausencias] = servicoDeTeste();
    $campos = static fn (Throwable $erro): array => $erro instanceof ValidationException ? $erro->fields() : [];
    $maria = $servico->criar(dadosValidos());
    $id = (int) $maria->id();
    $ausencias->criar(new Ausencia(null, $id, TipoAusencia::Ferias, '2024-01-10', '2024-01-20'));
    $ausencias->criar(new Ausencia(null, $id, TipoAusencia::LicencaMedica, '2025-06-10', '2025-06-20'));

    afirmarIgual(
        ['data_admissao' => 'A admissão não pode ser posterior à primeira ausência registrada (Férias de 10/01/2024 a 20/01/2024).'],
        $campos(capturar(static fn () => $servico->atualizar($id, dadosValidos(['data_admissao' => '2024-01-11'])))),
        'a admissão não passa da primeira ausência',
    );
    $casos++;
    afirmarIgual(
        '2024-01-10',
        $servico->atualizar($id, dadosValidos(['data_admissao' => '2024-01-10']))->dataAdmissao(),
        'mas pode coincidir com ela',
    );
    $casos++;

    afirmarIgual(
        ['data_desligamento' => 'Há uma ausência registrada até 20/06/2025 (Licença médica de 10/06/2025 a 20/06/2025). Ajuste ou exclua essa ausência antes de desligar nesta data.'],
        $campos(capturar(static fn () => $servico->desligar($id, ['data_desligamento' => '2025-06-15']))),
        'não desliga antes do fim de uma ausência registrada',
    );
    $casos++;

    $presente = $servico->ausenciasEmAndamento([$servico->buscar($id)]);
    afirmarIgual(
        [$id => 'licenca_medica'],
        array_map(static fn (Ausencia $a): string => $a->tipo->value, $presente),
        'ausenciasEmAndamento usa o "hoje" do serviço',
    );
    $casos++;

    $ausencias->remover(2);
    afirmarIgual(
        Situacao::Desligado,
        $servico->desligar($id, ['data_desligamento' => '2025-06-15'])->situacao(),
        'sem ausência depois da data, o desligamento passa',
    );
    $casos++;

    return $casos;
}
