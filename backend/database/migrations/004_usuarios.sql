-- Migração 004: login, sessões e perfis de acesso.
--
-- Perfis:
--   rh          → acesso completo, inclusive salários e cadastro de usuários;
--   gestor      → dados profissionais da equipe (o próprio departamento),
--                 sem salário nem documentos; registra férias da equipe;
--   funcionario → o próprio cadastro completo; dos colegas, só o diretório
--                 (nome, cargo, departamento, e-mail e telefone).
-- Gestor e funcionário são sempre ligados a um cadastro de funcionário (é
-- por ele que se sabe quem é a equipe e qual é "o próprio cadastro").
--
-- A senha fica só como hash (password_hash, bcrypt). A sessão é um token
-- aleatório entregue num cookie HttpOnly; no banco fica apenas o SHA-256 dele,
-- então quem ler o banco não consegue usar as sessões abertas.
--
-- O primeiro usuário RH é criado por bin/init-db.php quando a tabela está
-- vazia (ADMIN_EMAIL e ADMIN_SENHA no ambiente).

CREATE TABLE usuarios (
    id             INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email          VARCHAR(254) NOT NULL,
    senha_hash     VARCHAR(255) NOT NULL,
    perfil         VARCHAR(12)  NOT NULL,
    funcionario_id INT          NULL,
    ativo          TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT uq_usuarios_email UNIQUE (email),
    CONSTRAINT uq_usuarios_funcionario UNIQUE (funcionario_id),
    CONSTRAINT fk_usuarios_funcionario FOREIGN KEY (funcionario_id)
        REFERENCES funcionarios (id) ON DELETE CASCADE,
    CONSTRAINT ck_usuarios_perfil CHECK (perfil IN ('rh', 'gestor', 'funcionario')),
    CONSTRAINT ck_usuarios_ativo CHECK (ativo IN (0, 1)),
    CONSTRAINT ck_usuarios_vinculo CHECK (perfil = 'rh' OR funcionario_id IS NOT NULL)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Validade em texto ISO 8601 UTC ("2026-12-13T21:00:00Z"): comparada como
-- texto, na mesma ordem do tempo, sem depender do fuso da conexão.
CREATE TABLE sessoes (
    token_hash CHAR(64)    NOT NULL PRIMARY KEY,
    usuario_id INT         NOT NULL,
    expira_em  VARCHAR(20) NOT NULL,
    criado_em  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_sessoes_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios (id) ON DELETE CASCADE,
    INDEX idx_sessoes_expira (expira_em)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Tentativas de login com senha errada, por e-mail: depois de 5 em 15
-- minutos, o login daquele e-mail fica bloqueado até a janela passar.
CREATE TABLE falhas_de_login (
    id     INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email  VARCHAR(254) NOT NULL,
    quando VARCHAR(20)  NOT NULL,

    INDEX idx_falhas_de_login (email, quando)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
