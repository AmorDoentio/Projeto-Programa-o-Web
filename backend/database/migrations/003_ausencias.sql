-- Migração 003: férias e afastamentos ("ausências") do funcionário.
--
-- Cada linha é um período fechado [data_inicio, data_fim], com as duas datas
-- incluídas. As regras completas ficam no serviço (AusenciaService), que
-- responde 422 com a mensagem certa; o banco repete as essenciais para que
-- nenhum caminho grave um período impossível:
--   - fim não anterior ao início;
--   - férias de no máximo 30 dias;
--   - dois períodos do mesmo funcionário não se sobrepõem (gatilhos abaixo).
--
-- Excluir um funcionário (só permitido para cadastro feito por engano) leva
-- junto as ausências dele. Desligado não pode ser excluído, então o histórico
-- de quem saiu fica.

CREATE TABLE ausencias (
    id             INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
    funcionario_id INT          NOT NULL,
    tipo           VARCHAR(20)  NOT NULL,
    data_inicio    DATE         NOT NULL,
    data_fim       DATE         NOT NULL,
    observacao     VARCHAR(255) NOT NULL DEFAULT '',
    criado_em      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_ausencias_funcionario FOREIGN KEY (funcionario_id)
        REFERENCES funcionarios (id) ON DELETE CASCADE,
    CONSTRAINT ck_ausencias_tipo CHECK (tipo IN ('ferias', 'licenca_medica', 'licenca_maternidade', 'licenca_paternidade', 'outro')),
    CONSTRAINT ck_ausencias_periodo CHECK (data_fim >= data_inicio),
    CONSTRAINT ck_ausencias_ferias CHECK (tipo <> 'ferias' OR DATEDIFF(data_fim, data_inicio) + 1 <= 30),

    INDEX idx_ausencias_funcionario (funcionario_id, data_inicio),
    INDEX idx_ausencias_periodo (data_inicio, data_fim)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Dois períodos [a, b] e [c, d] se sobrepõem quando a <= d e c <= b.
-- SQLSTATE 23000 (violação de integridade): a API responde 409.
-- O DELIMITER funciona como no cliente "mariadb": quem lê este arquivo é o
-- Migrator, que separa os comandos pelo delimitador da vez.

DELIMITER //

CREATE TRIGGER ausencias_sem_sobreposicao_insert
BEFORE INSERT ON ausencias
FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM ausencias
         WHERE funcionario_id = NEW.funcionario_id
           AND data_inicio <= NEW.data_fim
           AND NEW.data_inicio <= data_fim
    ) THEN
        SIGNAL SQLSTATE '23000' SET MESSAGE_TEXT = 'ausencia_sobreposta';
    END IF;
END//

CREATE TRIGGER ausencias_sem_sobreposicao_update
BEFORE UPDATE ON ausencias
FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM ausencias
         WHERE funcionario_id = NEW.funcionario_id
           AND id <> NEW.id
           AND data_inicio <= NEW.data_fim
           AND NEW.data_inicio <= data_fim
    ) THEN
        SIGNAL SQLSTATE '23000' SET MESSAGE_TEXT = 'ausencia_sobreposta';
    END IF;
END//

DELIMITER ;
