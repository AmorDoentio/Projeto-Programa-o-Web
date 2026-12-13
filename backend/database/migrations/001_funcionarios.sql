-- Migração 001: cadastro de funcionários (substitui a tabela "pessoas").
--
-- Aplicada uma única vez por bin/init-db.php, que guarda no PRAGMA
-- user_version o número da última migração executada.
--
-- A tabela "pessoas" da versão anterior continha só dados de teste e não tem
-- os campos obrigatórios de um funcionário (nascimento, admissão, salário),
-- então não há como convertê-la: ela é removida.

DROP TABLE IF EXISTS pessoas;

CREATE TABLE funcionarios (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    nome              TEXT    NOT NULL,
    -- Nome em minúsculas e sem acentos, para a busca achar "José" com "jose".
    nome_busca        TEXT    NOT NULL,
    cpf               TEXT    NOT NULL UNIQUE,
    rg                TEXT    NOT NULL,
    data_nascimento   TEXT    NOT NULL,
    email             TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    telefone          TEXT    NOT NULL,
    -- Dinheiro em centavos inteiros: sem erro de arredondamento de ponto flutuante.
    salario_centavos  INTEGER NOT NULL CHECK (salario_centavos > 0),
    data_admissao     TEXT    NOT NULL,
    situacao          TEXT    NOT NULL DEFAULT 'ativo'
                      CHECK (situacao IN ('ativo', 'afastado', 'desligado')),
    data_desligamento TEXT,
    criado_em         TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em     TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),

    -- Desligado sempre tem data de desligamento, e só desligado tem.
    CHECK ((situacao = 'desligado') = (data_desligamento IS NOT NULL)),
    CHECK (data_desligamento IS NULL OR data_desligamento >= data_admissao)
);

CREATE INDEX idx_funcionarios_nome_busca ON funcionarios (nome_busca);
CREATE INDEX idx_funcionarios_situacao ON funcionarios (situacao);
