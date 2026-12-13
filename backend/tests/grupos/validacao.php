<?php

declare(strict_types=1);

use App\Domain\PessoaValidator;
use App\Domain\ValidationResult;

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
        'nome_genitora' => 'Ana Lima',
    ];
}

function testeValidacao(): int
{
    $casos = 0;
    $validador = new PessoaValidator();

    $resultado = $validador->validar(dadosValidos());
    afirmarIgual(true, $resultado->valido(), 'aceita os quatro campos válidos');
    $casos++;
    afirmarIgual([], $resultado->erros(), 'sem erro quando aceita');
    $casos++;
    afirmarIgual('11144477735', $resultado->dados()['cpf'], 'normaliza o CPF para dígitos');
    $casos++;

    $espacos = $validador->validar(dadosValidos([
        'nome' => '  Maria   da   Silva  ',
        'nome_genitora' => " Ana\tLima ",
    ]));
    afirmarIgual(
        ['Maria da Silva', 'Ana Lima'],
        [$espacos->dados()['nome'], $espacos->dados()['nome_genitora']],
        'colapsa espaços repetidos nos nomes',
    );
    $casos++;

    $recusas = [
        'nome vazio' => [['nome' => ''], 'O nome é obrigatório.'],
        'nome curto' => [['nome' => 'Jo'], 'O nome deve ter no mínimo 3 caracteres.'],
        'nome com número' => [['nome' => 'Maria 2'], 'O nome contém caracteres inválidos.'],
        'nome longo demais' => [['nome' => str_repeat('a', 121)], 'O nome deve ter no máximo 120 caracteres.'],
        'cpf vazio' => [['cpf' => ''], 'O CPF é obrigatório.'],
        'cpf curto' => [['cpf' => '123'], 'O CPF deve conter 11 dígitos.'],
        'cpf com verificador errado' => [['cpf' => '111.444.777-36'], 'O CPF informado é inválido.'],
        'rg vazio' => [['rg' => ''], 'O RG é obrigatório.'],
        'rg curto' => [['rg' => '123'], 'O RG deve ter entre 4 e 20 caracteres.'],
        'rg com símbolo' => [['rg' => 'MG@1234'], 'O RG contém caracteres inválidos.'],
        'genitora vazia' => [['nome_genitora' => ''], 'O nome da genitora é obrigatório.'],
        'genitora curta' => [['nome_genitora' => 'Al'], 'O nome da genitora deve ter no mínimo 3 caracteres.'],
    ];

    foreach ($recusas as $descricao => [$troca, $mensagem]) {
        $erros = $validador->validar(dadosValidos($troca))->erros();
        afirmarIgual([$mensagem], array_values($erros), "recusa $descricao com a mensagem certa");
        $casos++;
    }

    $naoTexto = $validador->validar(dadosValidos(['nome' => ['Maria']]));
    afirmarIgual('O campo nome deve ser um texto.', $naoTexto->erros()['nome'] ?? '', 'lista no lugar de texto tem mensagem de tipo');
    $casos++;

    $booleano = $validador->validar(dadosValidos(['rg' => true]));
    afirmarIgual('O campo rg deve ser um texto.', $booleano->erros()['rg'] ?? '', 'booleano no lugar de texto tem mensagem de tipo');
    $casos++;

    $nulo = $validador->validar(dadosValidos(['nome' => null]));
    afirmarIgual('O nome é obrigatório.', $nulo->erros()['nome'] ?? '', 'null continua sendo campo obrigatório');
    $casos++;

    $cpfNumero = $validador->validar(dadosValidos(['cpf' => 11144477735]));
    afirmarIgual(true, $cpfNumero->valido(), 'CPF enviado como número inteiro é aceito');
    $casos++;

    // Defeito 1: "José" com o acento como caractere combinante (NFD).
    $decomposto = $validador->validar(dadosValidos(['nome' => "Jose\u{0301} da Silva"]));
    afirmarIgual(true, $decomposto->valido(), 'aceita nome com acento decomposto (NFD)');
    $casos++;
    if (class_exists(Normalizer::class)) {
        afirmarIgual("Jos\u{00E9} da Silva", $decomposto->dados()['nome'], 'e guarda o nome composto (NFC)');
        $casos++;
    }

    $aceitos = ["D'Ávila Souza", 'Ana-Clara Reis', 'J. R. Tolkien', 'Maria Antônia Júnior'];
    foreach ($aceitos as $nomeAceito) {
        afirmarIgual(true, $validador->validar(dadosValidos(['nome' => $nomeAceito]))->valido(), "aceita o nome \"$nomeAceito\"");
        $casos++;
    }

    $novasRecusas = [
        // Defeito 2
        'nome só com pontuação' => [['nome' => 'Ana ---...'], 'O nome contém caracteres inválidos.'],
        'nome com hífen sobrando' => [['nome' => 'Ana- Maria'], 'O nome contém caracteres inválidos.'],
        // Defeito 3
        'rg sem números' => [['rg' => '....'], 'O RG deve conter números.'],
        'rg só com letras' => [['rg' => 'ABCDE'], 'O RG deve conter números.'],
        // Defeito 4
        'cpf com letras' => [['cpf' => 'abc111.444.777-35'], 'O CPF deve conter apenas números, pontos e hífen.'],
        'cpf com barra' => [['cpf' => '111/444/777-35'], 'O CPF deve conter apenas números, pontos e hífen.'],
        'cpf só com máscara' => [['cpf' => '...-'], 'O CPF deve conter 11 dígitos.'],
    ];

    foreach ($novasRecusas as $descricao => [$troca, $mensagem]) {
        $erros = $validador->validar(dadosValidos($troca))->erros();
        afirmarIgual([$mensagem], array_values($erros), "recusa $descricao com a mensagem certa");
        $casos++;
    }

    $tudoErrado = $validador->validar(['nome' => '', 'cpf' => '', 'rg' => '', 'nome_genitora' => '']);
    afirmarIgual(
        ['nome', 'cpf', 'rg', 'nome_genitora'],
        array_keys($tudoErrado->erros()),
        'devolve um erro por campo, todos os quatro',
    );
    $casos++;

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
