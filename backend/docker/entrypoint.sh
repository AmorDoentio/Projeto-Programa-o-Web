#!/bin/sh
set -eu

# Espera o MariaDB aceitar conexões, aplica as migrações que ainda faltam
# (idempotente) e, num banco vazio, carrega os dados de demonstração.
php /var/www/html/bin/init-db.php

# "$@" é o CMD do Dockerfile (apache2-foreground): respeita um CMD diferente
# passado no docker run/compose em vez de ignorá-lo.
exec docker-php-entrypoint "$@"
