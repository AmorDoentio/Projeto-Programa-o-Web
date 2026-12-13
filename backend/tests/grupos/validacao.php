<?php

declare(strict_types=1);

use App\Domain\FuncionarioValidator;
use App\Domain\ValidationResult;

/** "Hoje" fixo: as regras de data não podem depender do dia em que a suíte roda. */
function hojeDeTeste(): DateTimeImmutable
{
    return new DateTimeImmutable('2025-06-15');
}

function validadorDeTeste(): FuncionarioValidator
{
    return new FuncionarioValidator(hojeDeTeste());
}

/**
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function dadosValidos(array $troca = []): array
{
    return $troca + [
        'nome' => 'Maria da Silva',
        'cpf' => '111.444.777-35',
        'rg' => 'MG-1234',
        'data_nascimento' => '1990-05-10',
        'email' => 'maria@empresa.com.br',
        'telefone' => '(31) 98765-4321',
        'departamento_id' => 1,
        'cargo_id' => 1,
        'salario' => '4500.50',
        'data_admissao' => '2020-01-15',
    ];
}

function testeValidacao(): int
{
    $casos = 0;
    $validador = validadorDeTeste();

    $resultado = $validador->validar(dadosValidos());
    afirmarIgual(true, $resultado->valido(), 'aceita um cadastro completo e válido');
    $casos++;
    afirmarIgual([], $resultado->erros(), 'sem erro quando aceita');
    $casos++;
    afirmarIgual(
        ['11144477735', '31987654321', 450_050, 'ativo'],
        [
            $resultado->dados()['cpf'],
            $resultado->dados()['telefone'],
            $resultado->dados()['salario_centavos'],
            $resultado->dados()['situacao'],
        ],
        'normaliza CPF e telefone para dígitos, salário para centavos e situação para "ativo"',
    );
    $casos++;

    afirmarIgual(
        'maria@empresa.com.br',
        $validador->validar(dadosValidos(['email' => '  Maria@Empresa.COM.br ']))->dados()['email'],
        'guarda o e-mail aparado e em minúsculas',
    );
    $casos++;
    afirmarIgual(
        'Maria da Silva',
        $validador->validar(dadosValidos(['nome' => "  Maria   da \t Silva  "]))->dados()['nome'],
        'colapsa espaços repetidos no nome',
    );
    $casos++;

    $salarios = [
        'número inteiro' => [3500, 350_000],
        'número com decimais' => [3500.5, 350_050],
        'texto com centavos' => ['1412.00', 141_200],
        'texto com uma casa' => ['999.9', 99_990],
        'o teto exato' => ['1000000.00', 100_000_000],
    ];
    foreach ($salarios as $descricao => [$valor, $centavos]) {
        afirmarIgual(
            $centavos,
            $validador->validar(dadosValidos(['salario' => $valor]))->dados()['salario_centavos'],
            "salário como $descricao vira centavos exatos",
        );
        $casos++;
    }

    $recusas = [
        // Nome, CPF e RG: as regras da Fase 1 continuam valendo.
        'nome vazio' => [['nome' => ''], 'nome', 'O nome é obrigatório.'],
        'nome curto' => [['nome' => 'Jo'], 'nome', 'O nome deve ter no mínimo 3 caracteres.'],
        'nome com número' => [['nome' => 'Maria 2'], 'nome', 'O nome contém caracteres inválidos.'],
        'nome longo demais' => [['nome' => str_repeat('a', 121)], 'nome', 'O nome deve ter no máximo 120 caracteres.'],
        'nome só com pontuação' => [['nome' => 'Ana ---...'], 'nome', 'O nome contém caracteres inválidos.'],
        'nome com hífen sobrando' => [['nome' => 'Ana- Maria'], 'nome', 'O nome contém caracteres inválidos.'],
        'cpf vazio' => [['cpf' => ''], 'cpf', 'O CPF é obrigatório.'],
        'cpf curto' => [['cpf' => '123'], 'cpf', 'O CPF deve conter 11 dígitos.'],
        'cpf com verificador errado' => [['cpf' => '111.444.777-36'], 'cpf', 'O CPF informado é inválido.'],
        'cpf com letras' => [['cpf' => 'abc111.444.777-35'], 'cpf', 'O CPF deve conter apenas números, pontos e hífen.'],
        'cpf só com máscara' => [['cpf' => '...-'], 'cpf', 'O CPF deve conter 11 dígitos.'],
        'rg vazio' => [['rg' => ''], 'rg', 'O RG é obrigatório.'],
        'rg curto' => [['rg' => '123'], 'rg', 'O RG deve ter entre 4 e 20 caracteres.'],
        'rg com símbolo' => [['rg' => 'MG@1234'], 'rg', 'O RG contém caracteres inválidos.'],
        'rg sem números' => [['rg' => '....'], 'rg', 'O RG deve conter números.'],

        'nascimento vazio' => [['data_nascimento' => ''], 'data_nascimento', 'A data de nascimento é obrigatória.'],
        'nascimento em formato brasileiro' => [['data_nascimento' => '10/05/1990'], 'data_nascimento', 'A data de nascimento é inválida. Use o formato AAAA-MM-DD.'],
        'nascimento em 30 de fevereiro' => [['data_nascimento' => '1990-02-30'], 'data_nascimento', 'A data de nascimento é inválida. Use o formato AAAA-MM-DD.'],
        'nascimento no futuro' => [['data_nascimento' => '2025-06-16'], 'data_nascimento', 'A data de nascimento não pode estar no futuro.'],
        'nascimento antes de 1900' => [['data_nascimento' => '1899-12-31'], 'data_nascimento', 'A data de nascimento deve ser posterior a 01/01/1900.'],
        'menor de 14 anos na admissão' => [
            ['data_nascimento' => '2006-01-16', 'data_admissao' => '2020-01-15'],
            'data_nascimento',
            'O funcionário deve ter pelo menos 14 anos na data de admissão.',
        ],

        'e-mail vazio' => [['email' => ''], 'email', 'O e-mail é obrigatório.'],
        'e-mail sem arroba' => [['email' => 'maria.empresa.com'], 'email', 'O e-mail informado é inválido.'],
        'e-mail sem domínio com ponto' => [['email' => 'maria@empresa'], 'email', 'O e-mail informado é inválido.'],
        'e-mail com espaço' => [['email' => 'maria silva@empresa.com'], 'email', 'O e-mail informado é inválido.'],
        'e-mail longo demais' => [['email' => str_repeat('a', 250) . '@x.com'], 'email', 'O e-mail deve ter no máximo 254 caracteres.'],

        'telefone vazio' => [['telefone' => ''], 'telefone', 'O telefone é obrigatório.'],
        'telefone com +55' => [['telefone' => '+55 31 98765-4321'], 'telefone', 'O telefone deve conter apenas números, parênteses, espaços e hífen.'],
        'telefone com letras' => [['telefone' => '31 9876-ABCD'], 'telefone', 'O telefone deve conter apenas números, parênteses, espaços e hífen.'],
        'telefone sem DDD' => [['telefone' => '98765-4321'], 'telefone', 'O telefone deve ter DDD e número, com 10 ou 11 dígitos.'],
        'telefone com DDD 01' => [['telefone' => '(01) 3456-7890'], 'telefone', 'O DDD informado é inválido.'],
        'celular sem o 9' => [['telefone' => '(31) 88765-4321'], 'telefone', 'O celular deve começar com 9 depois do DDD.'],

        'salário vazio' => [['salario' => ''], 'salario', 'O salário é obrigatório.'],
        'salário ausente' => [['salario' => null], 'salario', 'O salário é obrigatório.'],
        'salário zero' => [['salario' => 0], 'salario', 'O salário deve ser maior que zero.'],
        'salário negativo' => [['salario' => '-100'], 'salario', 'O salário deve ser maior que zero.'],
        'salário negativo em número' => [['salario' => -0.01], 'salario', 'O salário deve ser maior que zero.'],
        'salário com três casas' => [['salario' => '100.123'], 'salario', 'O salário deve ter no máximo duas casas decimais.'],
        'salário número com três casas' => [['salario' => 12.345], 'salario', 'O salário deve ter no máximo duas casas decimais.'],
        'salário com vírgula' => [['salario' => '3.500,00'], 'salario', 'O salário deve ser um número, como 3500.00.'],
        'salário com letras' => [['salario' => 'R$ 3500'], 'salario', 'O salário deve ser um número, como 3500.00.'],
        'salário acima do teto' => [['salario' => '1000000.01'], 'salario', 'O salário deve ser de no máximo R$ 1.000.000,00.'],
        'salário booleano' => [['salario' => true], 'salario', 'O campo salario deve ser um número.'],

        'sem departamento' => [['departamento_id' => ''], 'departamento_id', 'Selecione o departamento.'],
        'departamento zero' => [['departamento_id' => 0], 'departamento_id', 'O departamento informado é inválido.'],
        'departamento com texto' => [['departamento_id' => 'TI'], 'departamento_id', 'O departamento informado é inválido.'],
        'sem cargo' => [['cargo_id' => null], 'cargo_id', 'Selecione o cargo.'],
        'cargo negativo' => [['cargo_id' => -3], 'cargo_id', 'O cargo informado é inválido.'],
        'cargo decimal' => [['cargo_id' => 1.5], 'cargo_id', 'O cargo informado é inválido.'],

        'admissão vazia' => [['data_admissao' => ''], 'data_admissao', 'A data de admissão é obrigatória.'],
        'admissão inválida' => [['data_admissao' => '2020-13-01'], 'data_admissao', 'A data de admissão é inválida. Use o formato AAAA-MM-DD.'],
        'admissão no futuro' => [['data_admissao' => '2025-06-16'], 'data_admissao', 'A data de admissão não pode estar no futuro.'],

        'situação desligado' => [['situacao' => 'desligado'], 'situacao', 'Para desligar um funcionário, use o desligamento, que registra a data.'],
        'situação desconhecida' => [['situacao' => 'férias'], 'situacao', 'A situação deve ser "ativo" ou "afastado".'],
    ];

    foreach ($recusas as $descricao => [$troca, $campo, $mensagem]) {
        $erros = $validador->validar(dadosValidos($troca))->erros();
        afirmarIgual([$campo => $mensagem], $erros, "recusa $descricao com a mensagem certa");
        $casos++;
    }

    $aceitos = [
        'nascimento em 29/02 de ano bissexto' => ['data_nascimento' => '2000-02-29', 'data_admissao' => '2024-03-01'],
        'admissão hoje' => ['data_admissao' => '2025-06-15'],
        '14 anos completos no dia da admissão' => ['data_nascimento' => '2006-01-15', 'data_admissao' => '2020-01-15'],
        'telefone fixo' => ['telefone' => '(11) 3456-7890'],
        'telefone só com dígitos' => ['telefone' => '11987654321'],
        'situação afastado' => ['situacao' => 'afastado'],
        'ids de departamento e cargo como texto (vindos de um select)' => ['departamento_id' => '2', 'cargo_id' => '7'],
        'e-mail com subdomínio e +' => ['email' => 'maria.silva+rh@mail.empresa.com.br'],
        "nome com apóstrofo (D'Ávila)" => ['nome' => "D'Ávila Souza"],
        'nome abreviado' => ['nome' => 'J. R. Tolkien'],
    ];
    foreach ($aceitos as $descricao => $troca) {
        $aceito = $validador->validar(dadosValidos($troca));
        afirmarIgual([], $aceito->erros(), "aceita $descricao");
        $casos++;
    }

    $tipos = [
        'nome' => [['Maria'], 'O campo nome deve ser um texto.'],
        'rg' => [true, 'O campo rg deve ser um texto.'],
        'email' => [42, 'O campo email deve ser um texto.'],
        'data_admissao' => [20200115, 'O campo data_admissao deve ser um texto.'],
    ];
    foreach ($tipos as $campo => [$valor, $mensagem]) {
        afirmarIgual(
            $mensagem,
            $validador->validar(dadosValidos([$campo => $valor]))->erros()[$campo] ?? '',
            "$campo com tipo errado tem mensagem de tipo",
        );
        $casos++;
    }

    afirmarIgual(
        true,
        $validador->validar(dadosValidos(['cpf' => 11144477735]))->valido(),
        'CPF enviado como número inteiro é aceito',
    );
    $casos++;

    // Defeito 1 da Fase 1: "José" com o acento como caractere combinante (NFD).
    $decomposto = $validador->validar(dadosValidos(['nome' => "Jose\u{0301} da Silva"]));
    afirmarIgual(true, $decomposto->valido(), 'aceita nome com acento decomposto (NFD)');
    $casos++;
    if (class_exists(Normalizer::class)) {
        afirmarIgual("Jos\u{00E9} da Silva", $decomposto->dados()['nome'], 'e guarda o nome composto (NFC)');
        $casos++;
    }

    $tudoErrado = $validador->validar([]);
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'data_nascimento', 'email', 'telefone', 'departamento_id', 'cargo_id', 'salario', 'data_admissao'],
        array_keys($tudoErrado->erros()),
        'corpo vazio devolve um erro por campo obrigatório (a situação tem padrão)',
    );
    $casos++;

    // Desligamento.
    $maria = funcionarioDeTeste();
    afirmarIgual(
        [],
        $validador->validarDesligamento(['data_desligamento' => '2025-06-15'], $maria)->erros(),
        'aceita desligamento hoje',
    );
    $casos++;
    afirmarIgual(
        [],
        $validador->validarDesligamento(['data_desligamento' => '2020-01-15'], $maria)->erros(),
        'aceita desligamento no próprio dia da admissão',
    );
    $casos++;

    $desligamentos = [
        'sem data' => [[], 'A data de desligamento é obrigatória.'],
        'data inválida' => [['data_desligamento' => '2025-02-29'], 'A data de desligamento é inválida. Use o formato AAAA-MM-DD.'],
        'no futuro' => [['data_desligamento' => '2025-06-16'], 'A data de desligamento não pode estar no futuro.'],
        'antes da admissão' => [['data_desligamento' => '2020-01-14'], 'A data de desligamento não pode ser anterior à admissão (15/01/2020).'],
        'com tipo errado' => [['data_desligamento' => ['2025-01-01']], 'O campo data_desligamento deve ser um texto.'],
    ];
    foreach ($desligamentos as $descricao => [$dados, $mensagem]) {
        afirmarIgual(
            ['data_desligamento' => $mensagem],
            $validador->validarDesligamento($dados, $maria)->erros(),
            "recusa desligamento $descricao",
        );
        $casos++;
    }

    return $casos;
}

function testeResultado(): int
{
    $casos = 0;

    $limpo = new ValidationResult(['nome' => 'Maria']);
    afirmarIgual(true, $limpo->valido(), 'resultado sem erro é válido');
    $casos++;

    $comFalha = $limpo->comErro('cpf', 'O CPF é obrigatório.');
    afirmarIgual(true, $limpo->valido(), 'comErro devolve nova instância e não altera a original');
    $casos++;
    afirmarIgual(false, $comFalha->valido(), 'o novo resultado é inválido');
    $casos++;
    afirmarIgual(['nome' => 'Maria'], $comFalha->dados(), 'e preserva os dados normalizados');
    $casos++;

    $segunda = $comFalha->comErro('cpf', 'outra mensagem');
    afirmarIgual(
        'O CPF é obrigatório.',
        $segunda->erros()['cpf'] ?? '',
        'acrescentar erro ao mesmo campo não sobrescreve o primeiro',
    );
    $casos++;

    return $casos;
}
