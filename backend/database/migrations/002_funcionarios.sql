-- Migração 002: cadastro de funcionários.
--
-- Departamento e cargo são obrigatórios, com chave estrangeira RESTRICT: o
-- banco recusa excluir departamento ou cargo que tenha funcionário vinculado,
-- mesmo que a API seja contornada.

CREATE TABLE funcionarios (
    id                INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome              VARCHAR(120) NOT NULL,
    -- Nome em minúsculas e sem acentos, para a busca achar "José" com "jose".
    nome_busca        VARCHAR(120) NOT NULL,
    cpf               CHAR(11)     NOT NULL,
    rg                VARCHAR(20)  NOT NULL,
    data_nascimento   DATE         NOT NULL,
    email             VARCHAR(254) NOT NULL,
    telefone          VARCHAR(11)  NOT NULL,
    departamento_id   INT          NOT NULL,
    cargo_id          INT          NOT NULL,
    salario_centavos  BIGINT       NOT NULL,
    data_admissao     DATE         NOT NULL,
    situacao          VARCHAR(10)  NOT NULL DEFAULT 'ativo',
    data_desligamento DATE         NULL,
    criado_em         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT uq_funcionarios_cpf UNIQUE (cpf),
    CONSTRAINT uq_funcionarios_email UNIQUE (email),
    CONSTRAINT fk_funcionarios_departamento FOREIGN KEY (departamento_id)
        REFERENCES departamentos (id) ON DELETE RESTRICT,
    CONSTRAINT fk_funcionarios_cargo FOREIGN KEY (cargo_id)
        REFERENCES cargos (id) ON DELETE RESTRICT,
    CONSTRAINT ck_funcionarios_salario CHECK (salario_centavos > 0),
    CONSTRAINT ck_funcionarios_situacao CHECK (situacao IN ('ativo', 'afastado', 'desligado')),
    -- Desligado sempre tem data de desligamento, e só desligado tem.
    CONSTRAINT ck_funcionarios_desligamento CHECK ((situacao = 'desligado') = (data_desligamento IS NOT NULL)),
    CONSTRAINT ck_funcionarios_datas CHECK (data_desligamento IS NULL OR data_desligamento >= data_admissao),

    INDEX idx_funcionarios_nome_busca (nome_busca),
    INDEX idx_funcionarios_situacao (situacao)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
