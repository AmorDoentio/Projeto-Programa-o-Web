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
-- então quem ler o arquivo do banco não consegue usar as sessões abertas.
--
-- O primeiro usuário RH é criado por bin/init-db.php quando a tabela está
-- vazia (ADMIN_EMAIL e ADMIN_SENHA no ambiente).

CREATE TABLE usuarios (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    email          TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    senha_hash     TEXT    NOT NULL,
    perfil         TEXT    NOT NULL CHECK (perfil IN ('rh', 'gestor', 'funcionario')),
    funcionario_id INTEGER UNIQUE REFERENCES funcionarios (id) ON DELETE CASCADE,
    ativo          INTEGER NOT NULL DEFAULT 1 CHECK (ativo IN (0, 1)),
    criado_em      TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em  TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),

    CHECK (perfil = 'rh' OR funcionario_id IS NOT NULL)
);

CREATE TABLE sessoes (
    token_hash TEXT    PRIMARY KEY,
    usuario_id INTEGER NOT NULL REFERENCES usuarios (id) ON DELETE CASCADE,
    expira_em  TEXT    NOT NULL,
    criado_em  TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now'))
);

CREATE INDEX idx_sessoes_usuario ON sessoes (usuario_id);

-- Tentativas de login com senha errada, por e-mail: depois de 5 em 15
-- minutos, o login daquele e-mail fica bloqueado até a janela passar.
CREATE TABLE falhas_de_login (
    id     INTEGER PRIMARY KEY AUTOINCREMENT,
    email  TEXT    NOT NULL COLLATE NOCASE,
    quando TEXT    NOT NULL
);

CREATE INDEX idx_falhas_de_login ON falhas_de_login (email, quando);
