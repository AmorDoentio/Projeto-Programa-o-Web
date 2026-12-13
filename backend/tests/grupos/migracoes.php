<?php

declare(strict_types=1);

use App\Database\Connection;
use App\Database\Migrator;

/**
 * Migrações: aplicadas uma vez, em ordem, e um banco da versão anterior
 * (tabela "pessoas", user_version 0) chega à versão atual.
 */
function testeMigracoes(): int
{
    $casos = 0;
    $diretorio = dirname(__DIR__, 2) . '/database/migrations';
    $total = count(glob($diretorio . '/*.sql') ?: []);

    $pdo = Connection::create(':memory:');
    $migrator = new Migrator($pdo, $diretorio);

    afirmarIgual(0, $migrator->versaoAtual(), 'banco novo começa na versão 0');
    $casos++;
    afirmarIgual($total, count($migrator->migrar()), 'a primeira execução aplica todas as migrações');
    $casos++;
    afirmarIgual($total, $migrator->versaoAtual(), 'e grava a versão no user_version');
    $casos++;
    afirmarIgual([], $migrator->migrar(), 'a segunda execução não repete nada');
    $casos++;

    // Banco da Fase 1: tabela pessoas com dados de teste, sem versão.
    $antigo = Connection::create(':memory:');
    $antigo->exec('CREATE TABLE pessoas (id INTEGER PRIMARY KEY, nome TEXT NOT NULL)');
    $antigo->exec("INSERT INTO pessoas (nome) VALUES ('Teste')");
    (new Migrator($antigo, $diretorio))->migrar();

    $tabelas = $antigo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
        ->fetchAll(PDO::FETCH_COLUMN);
    afirmar('o banco antigo ganha a tabela funcionarios', in_array('funcionarios', $tabelas, true));
    $casos++;
    afirmar('e perde a tabela pessoas', !in_array('pessoas', $tabelas, true));
    $casos++;

    // Banco da Fase 2: só a migração 001, com um funcionário já cadastrado.
    $fase2 = Connection::create(':memory:');
    $fase2->exec((string) file_get_contents($diretorio . '/001_funcionarios.sql'));
    $fase2->exec('PRAGMA user_version = 1');
    $fase2->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, salario_centavos, data_admissao)
         VALUES ('Ana', 'ana', '11144477735', 'X-1', '1990-01-01', 'ana@b.com', '31987654321', 350000, '2020-01-01'),
                ('Bia', 'bia', '52998224725', 'X-2', '1991-01-01', 'bia@b.com', '31987654322', 720000, '2021-01-01')",
    );
    (new Migrator($fase2, $diretorio))->migrar();
    afirmarIgual(
        [['Ana', 'Sem departamento', 'Sem cargo definido'], ['Bia', 'Sem departamento', 'Sem cargo definido']],
        $fase2->query(
            'SELECT f.nome, d.nome, c.nome FROM funcionarios f
               JOIN departamentos d ON d.id = f.departamento_id
               JOIN cargos c ON c.id = f.cargo_id ORDER BY f.id',
        )->fetchAll(PDO::FETCH_NUM),
        'a migração 002 leva os funcionários existentes para "Sem departamento" e "Sem cargo definido"',
    );
    $casos++;
    afirmarIgual(
        [350000, 720000],
        array_map('intval', $fase2->query('SELECT salario_minimo_centavos, salario_maximo_centavos FROM cargos')->fetch(PDO::FETCH_NUM)),
        'e a faixa do cargo provisório cobre os salários que já existiam',
    );
    $casos++;
    afirmarIgual(
        [0, 0],
        [
            (int) $pdo->query('SELECT COUNT(*) FROM departamentos')->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM cargos')->fetchColumn(),
        ],
        'num banco novo a migração 002 não cria cadastros provisórios',
    );
    $casos++;

    $pdo->exec("INSERT INTO departamentos (nome) VALUES ('Financeiro')");
    $pdo->exec("INSERT INTO cargos (nome, salario_minimo_centavos, salario_maximo_centavos) VALUES ('Analista', 100, 1000000)");

    // O CHECK do esquema: desligado sem data (ou ativo com data) é recusado no banco.
    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id, salario_centavos, data_admissao, situacao)
         VALUES ('A', 'a', '11144477735', 'X-1', '1990-01-01', 'a@b.com', '31987654321', 1, 1, 100, '2020-01-01', 'desligado')",
    ));
    afirmar('o banco recusa desligado sem data de desligamento', $erro instanceof PDOException);
    $casos++;

    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id, salario_centavos, data_admissao)
         VALUES ('A', 'a', '11144477735', 'X-1', '1990-01-01', 'a@b.com', '31987654321', 1, 1, 0, '2020-01-01')",
    ));
    afirmar('e salário zero', $erro instanceof PDOException);
    $casos++;

    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id, salario_centavos, data_admissao)
         VALUES ('A', 'a', '11144477735', 'X-1', '1990-01-01', 'a@b.com', '31987654321', 99, 1, 100, '2020-01-01')",
    ));
    afirmar('e departamento inexistente (chave estrangeira ligada)', $erro instanceof PDOException);
    $casos++;

    $pdo->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id, salario_centavos, data_admissao)
         VALUES ('A', 'a', '11144477735', 'X-1', '1990-01-01', 'a@b.com', '31987654321', 1, 1, 100, '2020-01-01')",
    );
    $erro = capturar(static fn () => $pdo->exec('DELETE FROM departamentos WHERE id = 1'));
    afirmar('e apagar departamento com funcionário (ON DELETE RESTRICT)', $erro instanceof PDOException);
    $casos++;

    return $casos;
}
