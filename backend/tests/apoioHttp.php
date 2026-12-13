<?php

declare(strict_types=1);

/**
 * Apoio da suíte HTTP: um pedido à API, o corpo decodificado e funcionários
 * descartáveis com CPF e e-mail inéditos. Sem estado global — cada chamada devolve o que
 * o teste precisa.
 */

/**
 * @param array<string, mixed>|null $dados
 * @param array<string, string> $cabecalhos
 * @return array{status: int, corpo: string, cabecalhos: array<string, string>}
 */
function api(string $metodo, string $caminho, ?array $dados = null, array $cabecalhos = []): array
{
    $corpo = $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE);

    // Sem Cookie explícito, o pedido vai como o RH (primeiro acesso criado
    // pelo init-db). Cookie '' manda o pedido sem sessão.
    if (!array_key_exists('Cookie', $cabecalhos)) {
        $cabecalhos['Cookie'] = 'sessao=' . sessaoDoRh();
    } elseif ($cabecalhos['Cookie'] === '') {
        unset($cabecalhos['Cookie']);
    }

    return requisitar(URL . $caminho, $metodo, $corpo, $cabecalhos + [
        'Content-Type' => 'application/json',
    ]);
}

/** Token do cookie "sessao" devolvido por um login, ou '' se não veio. */
function tokenDoLogin(array $resposta): string
{
    return preg_match('/sessao=([0-9a-f]{64})/', $resposta['cabecalhos']['set-cookie'] ?? '', $m) === 1 ? $m[1] : '';
}

/** Entra e devolve o token. */
function entrar(string $email, string $senha): string
{
    return tokenDoLogin(api('POST', '/auth/login', ['email' => $email, 'senha' => $senha], ['Cookie' => '']));
}

/** Sessão do RH, aberta uma vez por execução com ADMIN_EMAIL e ADMIN_SENHA. */
function sessaoDoRh(): string
{
    static $token = null;

    if ($token === null) {
        $token = entrar(getenv('ADMIN_EMAIL') ?: 'admin@empresa.com.br', getenv('ADMIN_SENHA') ?: 'Admin1234');

        if ($token === '') {
            throw new FalhaDeTeste('não consegui entrar como RH: confira ADMIN_EMAIL e ADMIN_SENHA');
        }
    }

    return $token;
}

/** Cabeçalho para um pedido com a sessão de outro usuário. */
function como(string $token): array
{
    return ['Cookie' => 'sessao=' . $token];
}

/**
 * @param array{status: int, corpo: string, cabecalhos: array<string, string>} $resposta
 * @return array<string, mixed>
 */
function corpo(array $resposta): array
{
    $dados = json_decode($resposta['corpo'], true);

    return is_array($dados) ? $dados : [];
}

/** Calcula um dígito verificador de CPF para uma base de 9 ou 10 dígitos. */
function digitoVerificador(string $base): int
{
    $soma = 0;
    $peso = strlen($base) + 1;

    for ($indice = 0; $indice < strlen($base); $indice++) {
        $soma += (int) $base[$indice] * ($peso - $indice);
    }

    $resto = $soma % 11;

    return $resto < 2 ? 0 : 11 - $resto;
}

/**
 * CPF válido e inédito: nove dígitos aleatórios + os dois verificadores.
 * Aleatório de propósito — duas pessoas rodando a suíte ao mesmo tempo não
 * disputam o mesmo CPF no UNIQUE nem apagam o funcionário uma da outra.
 */
function cpfNovo(): string
{
    do {
        $base = '';

        for ($indice = 0; $indice < 9; $indice++) {
            $base .= (string) random_int(0, 9);
        }
    } while (preg_match('/^(\d)\1{8}$/', $base) === 1);

    $primeiro = digitoVerificador($base);

    return $base . $primeiro . digitoVerificador($base . $primeiro);
}

/** Sufixo aleatório só com letras, para nomes inéditos de cadastros. */
function marcaNova(): string
{
    return ucfirst(strtr(bin2hex(random_bytes(4)), '0123456789', 'ghijklmnop'));
}

/**
 * Departamento e cargo de apoio, criados uma vez por execução: todo
 * funcionário precisa de um de cada. A faixa do cargo (R$ 1.000 a R$ 20.000)
 * cobre o salário padrão dos testes.
 *
 * @return array{departamento: int, cargo: int}
 */
function vinculosDeTeste(): array
{
    static $vinculos = null;

    if ($vinculos === null) {
        $marca = marcaNova();
        $departamento = corpo(api('POST', '/departamentos', ['nome' => "Testes $marca"]))['data']['id'] ?? 0;
        $cargo = corpo(api('POST', '/cargos', [
            'nome' => "Testador $marca",
            'salario_minimo' => '1000.00',
            'salario_maximo' => '20000.00',
        ]))['data']['id'] ?? 0;

        if ($departamento === 0 || $cargo === 0) {
            throw new FalhaDeTeste('não consegui criar o departamento e o cargo de apoio');
        }

        $vinculos = ['departamento' => (int) $departamento, 'cargo' => (int) $cargo];
    }

    return $vinculos;
}

/**
 * Funcionário completo e válido, com CPF e e-mail inéditos.
 *
 * @param array<string, mixed> $troca
 * @return array<string, mixed>
 */
function funcionario(array $troca = []): array
{
    return $troca + [
        'nome' => 'Maria da Silva',
        'cpf' => cpfNovo(),
        'rg' => 'MG-1234',
        'data_nascimento' => '1990-05-10',
        'email' => 'teste.' . bin2hex(random_bytes(6)) . '@empresa.com.br',
        'telefone' => '(31) 98765-4321',
        'departamento_id' => vinculosDeTeste()['departamento'],
        'cargo_id' => vinculosDeTeste()['cargo'],
        'salario' => '4500.50',
        'data_admissao' => '2020-01-15',
    ];
}

function cadastrar(array $dados): int
{
    return (int) (corpo(api('POST', '/funcionarios', $dados))['data']['id'] ?? 0);
}

/** Só funciona para quem não foi desligado: desligado é histórico. */
function apagar(int $id): void
{
    if ($id > 0) {
        api('DELETE', '/funcionarios/' . $id);
    }
}
