<?php

declare(strict_types=1);

use App\Config\Config;
use App\Database\Connection;
use App\Database\Migrator;

require dirname(__DIR__) . '/src/autoload.php';

$dbPath = Config::dbPath();
$dbDir = dirname($dbPath);

if (!is_dir($dbDir) && !mkdir($dbDir, 0775, true) && !is_dir($dbDir)) {
    fwrite(STDERR, sprintf("[init-db] Não foi possível criar o diretório: %s%s", $dbDir, PHP_EOL));
    exit(1);
}

$migrator = new Migrator(Connection::create($dbPath), dirname(__DIR__) . '/database/migrations');

foreach ($migrator->migrar() as $aplicada) {
    fwrite(STDOUT, sprintf("[init-db] Migração aplicada: %s%s", $aplicada, PHP_EOL));
}

fwrite(STDOUT, sprintf("[init-db] Banco pronto em %s (versão %d)%s", $dbPath, $migrator->versaoAtual(), PHP_EOL));
