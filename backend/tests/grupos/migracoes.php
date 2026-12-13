<?php

declare(strict_types=1);

use App\Database\Migrator;

/**
 * Migrações no MariaDB: aplicadas uma vez, em ordem, registradas na tabela
 * "migracoes"; e as regras que ficam no próprio banco (CHECK, chave
 * estrangeira e gatilho contra ausências sobrepostas).
 */
function testeMigracoes(): int
{
    $casos = 0;
    $diretorio = dirname(__DIR__, 2) . '/database/migrations';
    $total = count(glob($diretorio . '/*.sql') ?: []);

    // Banco vazio de verdade: bancoDeTeste já migra, então apaga tudo de novo.
    $pdo = bancoDeTeste(false);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabela) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $tabela) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

    $migrator = new Migrator($pdo, $diretorio);

    afirmarIgual(0, $migrator->versaoAtual(), 'banco novo começa na versão 0');
    $casos++;
    afirmarIgual($total, count($migrator->migrar()), 'a primeira execução aplica todas as migrações');
    $casos++;
    afirmarIgual($total, $migrator->versaoAtual(), 'e registra a versão na tabela migracoes');
    $casos++;
    afirmarIgual([], $migrator->migrar(), 'a segunda execução não repete nada');
    $casos++;

    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    sort($tabelas);
    afirmarIgual(
        ['ausencias', 'cargos', 'departamentos', 'falhas_de_login', 'funcionarios', 'migracoes', 'sessoes', 'usuarios'],
        $tabelas,
        'todas as tabelas do sistema existem',
    );
    $casos++;

    $motores = $pdo->query(
        "SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()",
    )->fetchAll(PDO::FETCH_COLUMN);
    afirmarIgual(['InnoDB'], $motores, 'todas em InnoDB (chaves estrangeiras e transações)');
    $casos++;

    $gatilhos = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_COLUMN);
    sort($gatilhos);
    afirmarIgual(
        ['ausencias_sem_sobreposicao_insert', 'ausencias_sem_sobreposicao_update'],
        $gatilhos,
        'os gatilhos contra ausências sobrepostas foram criados',
    );
    $casos++;

    afirmarIgual(
        ["CREATE TABLE a (x INT)", "CREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW BEGIN\n  SET NEW.x = 1;\nEND", 'SELECT 1'],
        Migrator::comandos("-- comentário\nCREATE TABLE a (x INT);\n\nDELIMITER //\nCREATE TRIGGER t BEFORE INSERT ON a FOR EACH ROW BEGIN\n  SET NEW.x = 1;\nEND //\nDELIMITER ;\nSELECT 1;\n"),
        'o separador de comandos respeita DELIMITER e ignora comentários',
    );
    $casos++;

    afirmarIgual(
        [0, 0],
        [
            (int) $pdo->query('SELECT COUNT(*) FROM departamentos')->fetchColumn(),
            (int) $pdo->query('SELECT COUNT(*) FROM cargos')->fetchColumn(),
        ],
        'as migrações não criam cadastros (os dados de demonstração vêm à parte)',
    );
    $casos++;

    $pdo->exec("INSERT INTO departamentos (nome) VALUES ('Financeiro')");
    $pdo->exec("INSERT INTO cargos (nome, salario_minimo_centavos, salario_maximo_centavos) VALUES ('Analista', 100, 1000000)");

    $erro = capturar(static fn () => $pdo->exec("INSERT INTO departamentos (nome) VALUES ('FINANCEIRO')"));
    afirmar('nome de departamento é único sem diferenciar maiúsculas', $erro instanceof PDOException);
    $casos++;

    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO cargos (nome, salario_minimo_centavos, salario_maximo_centavos) VALUES ('Estagiário', 5000, 100)",
    ));
    afirmar('o banco recusa faixa salarial invertida', $erro instanceof PDOException);
    $casos++;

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
    // O InnoDB gasta um id em cada INSERT recusado: o funcionário não é o 1.
    $id = (int) $pdo->lastInsertId();
    $erro = capturar(static fn () => $pdo->exec('DELETE FROM departamentos WHERE id = 1'));
    afirmar('e apagar departamento com funcionário (ON DELETE RESTRICT)', $erro instanceof PDOException);
    $casos++;

    $pdo->exec("INSERT INTO ausencias (funcionario_id, tipo, data_inicio, data_fim) VALUES ($id, 'ferias', '2024-01-10', '2024-01-20')");
    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO ausencias (funcionario_id, tipo, data_inicio, data_fim) VALUES ($id, 'outro', '2024-01-20', '2024-01-25')",
    ));
    afirmar(
        'o gatilho recusa ausência sobreposta com SQLSTATE 23000 e a mensagem ausencia_sobreposta',
        $erro instanceof PDOException && $erro->getCode() === '23000' && str_contains($erro->getMessage(), 'ausencia_sobreposta'),
    );
    $casos++;

    $pdo->exec("INSERT INTO ausencias (funcionario_id, tipo, data_inicio, data_fim) VALUES ($id, 'outro', '2024-01-21', '2024-01-25')");
    $segunda = (int) $pdo->lastInsertId();
    $erro = capturar(static fn () => $pdo->exec("UPDATE ausencias SET data_inicio = '2024-01-15' WHERE id = $segunda"));
    afirmar('e também na alteração', $erro instanceof PDOException && str_contains($erro->getMessage(), 'ausencia_sobreposta'));
    $casos++;

    $erro = capturar(static fn () => $pdo->exec(
        "INSERT INTO ausencias (funcionario_id, tipo, data_inicio, data_fim) VALUES ($id, 'ferias', '2024-03-01', '2024-03-31')",
    ));
    afirmar('e o CHECK recusa férias de 31 dias', $erro instanceof PDOException);
    $casos++;

    return $casos;
}
