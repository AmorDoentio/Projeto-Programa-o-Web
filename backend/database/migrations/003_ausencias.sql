-- Migração 003: férias e afastamentos ("ausências") do funcionário.
--
-- Cada linha é um período fechado [data_inicio, data_fim], com as duas datas
-- incluídas. As regras completas ficam no serviço (AusenciaService), que
-- responde 422 com a mensagem certa; o banco repete as essenciais para que
-- nenhum caminho grave um período impossível:
--   - fim não anterior ao início;
--   - férias de no máximo 30 dias;
--   - dois períodos do mesmo funcionário não se sobrepõem (gatilhos abaixo,
--     que também cobrem dois pedidos simultâneos).
--
-- Excluir um funcionário (só permitido para cadastro feito por engano) leva
-- junto as ausências dele. Desligado não pode ser excluído, então o histórico
-- de quem saiu fica.

CREATE TABLE ausencias (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    funcionario_id INTEGER NOT NULL REFERENCES funcionarios (id) ON DELETE CASCADE,
    tipo           TEXT    NOT NULL
                   CHECK (tipo IN ('ferias', 'licenca_medica', 'licenca_maternidade', 'licenca_paternidade', 'outro')),
    data_inicio    TEXT    NOT NULL,
    data_fim       TEXT    NOT NULL,
    observacao     TEXT    NOT NULL DEFAULT '',
    criado_em      TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),
    atualizado_em  TEXT    NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%SZ', 'now')),

    CHECK (data_fim >= data_inicio),
    CHECK (tipo <> 'ferias' OR julianday(data_fim) - julianday(data_inicio) + 1 <= 30)
);

CREATE INDEX idx_ausencias_funcionario ON ausencias (funcionario_id, data_inicio);
CREATE INDEX idx_ausencias_periodo ON ausencias (data_inicio, data_fim);

-- Dois períodos [a, b] e [c, d] se sobrepõem quando a <= d e c <= b.
CREATE TRIGGER ausencias_sem_sobreposicao_insert
BEFORE INSERT ON ausencias
WHEN EXISTS (
    SELECT 1 FROM ausencias
     WHERE funcionario_id = NEW.funcionario_id
       AND data_inicio <= NEW.data_fim
       AND NEW.data_inicio <= data_fim
)
BEGIN
    SELECT RAISE(ABORT, 'ausencia_sobreposta');
END;

CREATE TRIGGER ausencias_sem_sobreposicao_update
BEFORE UPDATE OF funcionario_id, data_inicio, data_fim ON ausencias
WHEN EXISTS (
    SELECT 1 FROM ausencias
     WHERE funcionario_id = NEW.funcionario_id
       AND id <> NEW.id
       AND data_inicio <= NEW.data_fim
       AND NEW.data_inicio <= data_fim
)
BEGIN
    SELECT RAISE(ABORT, 'ausencia_sobreposta');
END;
