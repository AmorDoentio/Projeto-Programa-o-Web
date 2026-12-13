<?php

declare(strict_types=1);

/**
 * Suíte de unidade: nada de rede, nada de Apache, nada de banco em arquivo.
 *
 *   php backend/tests/unidade.php
 *   docker compose --profile testes run --rm unidade
 *
 * Cada grupo devolve quantos casos rodou; o contrato roda duas vezes, uma
 * contra o SQLite em memória e outra contra o dublê.
 */

require __DIR__ . '/assertivas.php';
require_once dirname(__DIR__) . '/src/autoload.php';
require_once __DIR__ . '/repositorioEmMemoria.php';
require_once __DIR__ . '/contrato.php';

foreach (glob(__DIR__ . '/grupos/*.php') ?: [] as $arquivo) {
    require_once $arquivo;
}

/**
 * SQLite em memória com as mesmas migrações do container: contrato sem
 * arquivo. Já vem com dois departamentos e dois cargos (ids 1 e 2), porque
 * todo funcionário precisa de um de cada.
 */
function bancoEmMemoria(bool $comCadastros = true): PDO
{
    $pdo = App\Database\Connection::create(':memory:');
    (new App\Database\Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrar();

    if ($comCadastros) {
        $pdo->exec("INSERT INTO departamentos (nome) VALUES ('Financeiro'), ('Tecnologia')");
        $pdo->exec("INSERT INTO cargos (nome, salario_minimo_centavos, salario_maximo_centavos)
                    VALUES ('Analista', 100000, 2000000), ('Gerente', 500000, 5000000)");
    }

    return $pdo;
}

$testes = [
    'cpf' => 'testeCpf',
    'validação' => 'testeValidacao',
    'resultado' => 'testeResultado',
    'rotas' => 'testeRotas',
    'serviço' => 'testeServico',
    'texto e filtro' => 'testeTexto',
    'migrações' => 'testeMigracoes',
    'departamentos e cargos' => 'testeCadastros',
    'férias e afastamentos' => 'testeAusencias',
    'login e perfis' => 'testeAcesso',
    'dados de demonstração' => 'testeDemonstracao',
    'erros' => 'testeErros',
    'contrato: SQLite' => static fn (): int
        => contrato(new App\Repository\PdoFuncionarioRepository(bancoEmMemoria()), 'sqlite'),
    'contrato: memória' => static fn (): int => contrato(new FuncionarioRepositoryEmMemoria(), 'memória'),
];

$inicio = hrtime(true);
$falhas = 0;
$casos = 0;

foreach ($testes as $nome => $funcao) {
    try {
        $quantos = $funcao();
        $casos += $quantos;
        echo "ok    $nome ($quantos casos)\n";
    } catch (Throwable $erro) {
        $falhas++;
        echo "FALHA $nome\n      "
            . str_replace("\n", "\n      ", $erro->getMessage()) . "\n";
    }
}

$duracao = (hrtime(true) - $inicio) / 1e6;

echo "\n" . count($testes) . " grupos, $casos casos, $falhas falha(s) em "
    . number_format($duracao, 1, ',', '.') . " ms\n";

exit($falhas === 0 ? 0 : 1);
