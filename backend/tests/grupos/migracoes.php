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

    // O CHECK do esquema: desligado sem data (ou ativo com data) é recusado no banco.
    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, salario_centavos, data_admissao, situacao)
         VALUES ('A', 'a', '11144477735', 'X-1', '1990-01-01', 'a@b.com', '31987654321', 100, '2020-01-01', 'desligado')",
    ));
    afirmar('o banco recusa desligado sem data de desligamento', $erro instanceof PDOException);
    $casos++;

    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO funcionarios (nome, nome_busca, cpf, rg, data_nascimento, email, telefone, salario_centavos, data_admissao)
         VALUES ('A', 'a', '11144477735', 'X-1', '1990-01-01', 'a@b.com', '31987654321', 0, '2020-01-01')",
    ));
    afirmar('e salário zero', $erro instanceof PDOException);
    $casos++;

    return $casos;
}
