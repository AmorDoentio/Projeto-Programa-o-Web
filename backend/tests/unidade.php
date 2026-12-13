<?php

declare(strict_types=1);

/**
 * Suíte de unidade e de integração com o banco: sem Apache e sem rede além
 * do MariaDB de teste (as partes que tocam o banco usam uma base própria).
 *
 *   php backend/tests/unidade.php
 *   docker compose --profile testes run --rm unidade
 *
 * Cada grupo devolve quantos casos rodou; o contrato roda duas vezes, uma
 * contra o MariaDB de teste e outra contra o dublê.
 */

require __DIR__ . '/assertivas.php';
require_once dirname(__DIR__) . '/src/autoload.php';
require_once __DIR__ . '/repositorioEmMemoria.php';
require_once __DIR__ . '/contrato.php';

foreach (glob(__DIR__ . '/grupos/*.php') ?: [] as $arquivo) {
    require_once $arquivo;
}

/**
 * Banco de teste no MariaDB, recriado do zero a cada chamada: todas as
 * tabelas são apagadas e as migrações rodam de novo (os ids recomeçam em 1).
 * Já vem com dois departamentos e dois cargos (ids 1 e 2), porque todo
 * funcionário precisa de um de cada.
 *
 * Usa a base de DB_NAME (padrão "gestao_testes"). Por segurança, recusa
 * apagar uma base cujo nome não tenha "test".
 */
function bancoDeTeste(bool $comCadastros = true): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $config = App\Config\Config::banco();
        $config['banco'] = getenv('DB_NAME') ?: 'gestao_testes';

        if (!str_contains($config['banco'], 'test')) {
            throw new RuntimeException('A suíte apaga as tabelas: use uma base de teste (DB_NAME com "test"), não ' . $config['banco']);
        }

        $pdo = App\Database\Connection::aguardar(30, 1000, $config);
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabela) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $tabela) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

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
    'contrato: MariaDB' => static fn (): int
        => contrato(new App\Repository\PdoFuncionarioRepository(bancoDeTeste()), 'mariadb'),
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
