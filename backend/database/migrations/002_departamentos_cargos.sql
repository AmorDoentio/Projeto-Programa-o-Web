-- Migração 002: departamentos, cargos e o vínculo do funcionário com os dois.
--
-- Todo funcionário passa a ter departamento e cargo obrigatórios. O SQLite não
-- sabe acrescentar uma coluna NOT NULL com chave estrangeira a uma tabela que
-- já tem linhas, então a tabela funcionarios é recriada e os dados copiados.
--
-- Funcionários cadastrados antes desta migração (se houver) vão para o
-- departamento "Sem departamento" e o cargo "Sem cargo definido", cuja faixa
-- salarial cobre os salários que já existiam. Esses dois só são criados quando
-- há alguém para receber; num banco novo nada é inserido.

CREATE TABLE departamentos (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    nome          TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    descricao     TEXT    NOT NULL DEFAULT '',
    criado_em     TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now'))
);

CREATE TABLE cargos (
    id                      INTEGER PRIMARY KEY AUTOINCREMENT,
    nome                    TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    salario_minimo_centavos INTEGER NOT NULL CHECK (salario_minimo_centavos > 0),
    salario_maximo_centavos INTEGER NOT NULL,
    criado_em               TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em           TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),

    CHECK (salario_maximo_centavos >= salario_minimo_centavos)
);

INSERT INTO departamentos (nome, descricao)
SELECT 'Sem departamento', 'Criado na atualização do sistema para os funcionários já cadastrados.'
 WHERE EXISTS (SELECT 1 FROM funcionarios);

INSERT INTO cargos (nome, salario_minimo_centavos, salario_maximo_centavos)
SELECT 'Sem cargo definido', MIN(salario_centavos), MAX(salario_centavos)
  FROM funcionarios
HAVING COUNT(*) > 0;

CREATE TABLE funcionarios_nova (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    nome              TEXT    NOT NULL,
    nome_busca        TEXT    NOT NULL,
    cpf               TEXT    NOT NULL UNIQUE,
    rg                TEXT    NOT NULL,
    data_nascimento   TEXT    NOT NULL,
    email             TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    telefone          TEXT    NOT NULL,
    -- RESTRICT: o banco recusa excluir departamento ou cargo que tenha
    -- funcionário vinculado, mesmo que a API seja contornada.
    departamento_id   INTEGER NOT NULL REFERENCES departamentos (id) ON DELETE RESTRICT,
    cargo_id          INTEGER NOT NULL REFERENCES cargos (id) ON DELETE RESTRICT,
    salario_centavos  INTEGER NOT NULL CHECK (salario_centavos > 0),
    data_admissao     TEXT    NOT NULL,
    situacao          TEXT    NOT NULL DEFAULT 'ativo'
                      CHECK (situacao IN ('ativo', 'afastado', 'desligado')),
    data_desligamento TEXT,
    criado_em         TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em     TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),

    CHECK ((situacao = 'desligado') = (data_desligamento IS NOT NULL)),
    CHECK (data_desligamento IS NULL OR data_desligamento >= data_admissao)
);

INSERT INTO funcionarios_nova
    (id, nome, nome_busca, cpf, rg, data_nascimento, email, telefone, departamento_id, cargo_id,
     salario_centavos, data_admissao, situacao, data_desligamento, criado_em, atualizado_em)
SELECT id, nome, nome_busca, cpf, rg, data_nascimento, email, telefone,
       (SELECT id FROM departamentos WHERE nome = 'Sem departamento'),
       (SELECT id FROM cargos WHERE nome = 'Sem cargo definido'),
       salario_centavos, data_admissao, situacao, data_desligamento, criado_em, atualizado_em
  FROM funcionarios;

DROP TABLE funcionarios;
ALTER TABLE funcionarios_nova RENAME TO funcionarios;

CREATE INDEX idx_funcionarios_nome_busca ON funcionarios (nome_busca);
CREATE INDEX idx_funcionarios_situacao ON funcionarios (situacao);
CREATE INDEX idx_funcionarios_departamento ON funcionarios (departamento_id);
CREATE INDEX idx_funcionarios_cargo ON funcionarios (cargo_id);
