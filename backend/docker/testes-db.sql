-- Só para o MariaDB dos testes (serviço db-testes do docker-compose):
-- a suíte HTTP usa uma base própria, separada da base da suíte de unidade.
CREATE DATABASE IF NOT EXISTS gestao_testes_http CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON gestao_testes_http.* TO 'gestao'@'%';
