<?php

declare(strict_types=1);

use App\Database\DadosDeDemonstracao;
use App\Domain\Cpf;
use App\Domain\Senha;

/**
 * Dados de demonstração num banco em memória: passam por todas as regras
 * (a carga usaria os serviços e falharia se não passassem), cobrem cada
 * situação que a tela mostra e trazem um acesso de cada perfil.
 */
function testeDemonstracao(): int
{
    $pdo = bancoEmMemoria(false);
    $criados = DadosDeDemonstracao::noBanco($pdo)->carregar();
    afirmarIgual(
        ['departamentos' => 5, 'cargos' => 7, 'funcionarios' => 20, 'ausencias' => 12, 'usuarios' => 3],
        $criados,
        'a carga cria departamentos, cargos, funcionários, ausências e acessos',
    );

    $contar = static fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();
    afirmarIgual(
        [17, 1, 2],
        [
            $contar("SELECT COUNT(*) FROM funcionarios WHERE situacao = 'ativo'"),
            $contar("SELECT COUNT(*) FROM funcionarios WHERE situacao = 'afastado'"),
            $contar("SELECT COUNT(*) FROM funcionarios WHERE situacao = 'desligado'"),
        ],
        'há ativos, um afastado e dois desligados (histórico)',
    );

    $cpfs = $pdo->query('SELECT cpf FROM funcionarios')->fetchAll(PDO::FETCH_COLUMN);
    afirmar('todos os CPFs gerados são válidos e diferentes', count(array_unique($cpfs)) === 20
        && array_filter($cpfs, static fn (string $c): bool => !(new Cpf($c))->valido()) === []);

    $hoje = date('Y-m-d');
    afirmarIgual(
        [true, true, true],
        [
            $contar("SELECT COUNT(*) FROM ausencias WHERE data_inicio <= '$hoje' AND data_fim >= '$hoje'") >= 3,
            $contar("SELECT COUNT(*) FROM ausencias WHERE data_inicio > '$hoje'") >= 4,
            $contar("SELECT COUNT(*) FROM ausencias WHERE data_fim < '$hoje'") >= 3,
        ],
        'ausências em andamento, agendadas e concluídas em relação a hoje',
    );

    $usuarios = $pdo->query('SELECT email, perfil, senha_hash FROM usuarios ORDER BY email')->fetchAll();
    $senhas = array_column(DadosDeDemonstracao::ACESSOS, 'senha', 'email');
    afirmarIgual(
        ['funcionario@empresa.com.br' => 'funcionario', 'gestor@empresa.com.br' => 'gestor', 'rh@empresa.com.br' => 'rh'],
        array_column($usuarios, 'perfil', 'email'),
        'um acesso de cada perfil',
    );
    afirmar('as senhas documentadas conferem com o hash', array_filter(
        $usuarios,
        static fn (array $u): bool => !Senha::confere($senhas[$u['email']], $u['senha_hash']),
    ) === []);

    $gestorDepto = $contar("SELECT f.departamento_id FROM usuarios u JOIN funcionarios f ON f.id = u.funcionario_id WHERE u.perfil = 'gestor'");
    $funcDepto = $contar("SELECT f.departamento_id FROM usuarios u JOIN funcionarios f ON f.id = u.funcionario_id WHERE u.perfil = 'funcionario'");
    afirmarIgual($gestorDepto, $funcDepto, 'o funcionário de demonstração é da equipe do gestor de demonstração');

    return 7;
}
