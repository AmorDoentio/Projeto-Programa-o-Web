<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\Connection;
use App\Database\Migrator;
use App\Domain\Perfil;
use App\Domain\Senha;
use App\Domain\Usuario;
use App\Repository\PdoUsuarioRepository;

require dirname(__DIR__) . '/src/autoload.php';

$dbPath = Config::dbPath();
$dbDir = dirname($dbPath);

if (!is_dir($dbDir) && !mkdir($dbDir, 0775, true) && !is_dir($dbDir)) {
    fwrite(STDERR, sprintf("[init-db] Não foi possível criar o diretório: %s%s", $dbDir, PHP_EOL));
    exit(1);
}

$pdo = Connection::create($dbPath);
$migrator = new Migrator($pdo, dirname(__DIR__) . '/database/migrations');

foreach ($migrator->migrar() as $aplicada) {
    fwrite(STDOUT, sprintf("[init-db] Migração aplicada: %s%s", $aplicada, PHP_EOL));
}

// Sem nenhum usuário, ninguém entraria: cria o primeiro acesso do RH.
$usuarios = new PdoUsuarioRepository($pdo);

if ($usuarios->contar() === 0) {
    [$email, $senha] = Config::administradorInicial();
    $erro = Senha::erro($senha, 'ADMIN_SENHA');

    if ($erro !== null) {
        fwrite(STDERR, '[init-db] ' . $erro . PHP_EOL);
        exit(1);
    }

    $usuarios->criar(new Usuario(null, strtolower($email), Senha::hash($senha), Perfil::Rh));
    fwrite(STDOUT, sprintf("[init-db] Primeiro acesso do RH criado: %s (troque a senha depois de entrar)%s", $email, PHP_EOL));
}

fwrite(STDOUT, sprintf("[init-db] Banco pronto em %s (versão %d)%s", $dbPath, $migrator->versaoAtual(), PHP_EOL));
