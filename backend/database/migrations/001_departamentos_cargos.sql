-- Migração 001: departamentos e cargos (MariaDB / MySQL).
--
-- Aplicada uma única vez por bin/init-db.php, que registra cada migração
-- executada na tabela "migracoes".
--
-- Todas as tabelas usam InnoDB (transações e chaves estrangeiras) e
-- utf8mb4_unicode_ci: acentos e emojis gravados corretamente, e comparação
-- de texto sem diferenciar maiúsculas ("TI" = "ti"), que é o que se quer
-- para nomes únicos e e-mails.

CREATE TABLE departamentos (
    id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(80)  NOT NULL,
    descricao     VARCHAR(255) NOT NULL DEFAULT '',
    criado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT uq_departamentos_nome UNIQUE (nome)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Dinheiro em centavos inteiros: sem erro de arredondamento de ponto flutuante.
CREATE TABLE cargos (
    id                      INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome                    VARCHAR(80) NOT NULL,
    salario_minimo_centavos BIGINT      NOT NULL,
    salario_maximo_centavos BIGINT      NOT NULL,
    criado_em               DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em           DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT uq_cargos_nome UNIQUE (nome),
    CONSTRAINT ck_cargos_minimo CHECK (salario_minimo_centavos > 0),
    CONSTRAINT ck_cargos_faixa CHECK (salario_maximo_centavos >= salario_minimo_centavos)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
